<?php

namespace Tests\Feature\Api;

use App\Models\MoneyLedgerEntry;
use App\Models\PathQuest;
use App\Models\Payment;
use App\Models\PendingReward;
use App\Models\Progression;
use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** The admin reset (#284) also brings the player's paths, quests and level grants back to a first join. */
class ProgressionResetPathsTest extends ApiTestCase
{
    private const QUEST = 'arffornia:workshop/alloy_run';

    protected function setUp(): void
    {
        parent::setUp();
        config(['progression.allow_reset' => true]);
        Carbon::setTestNow('2026-12-17 12:00:00');
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        $this->artisan('paths:seed-quests')->assertSuccessful();
    }

    private function reset(User $player, ?string $scope = null): TestResponse
    {
        $body = ['player_uuid' => $player->uuid] + ($scope === null ? [] : ['scope' => $scope]);

        return $this->asService('progression_editor')->postJson('/api/progression/reset', $body);
    }

    private function choose(User $player, string $path): TestResponse
    {
        return $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/active", ['path' => $path]);
    }

    private function completeQuest(User $player, string $key = 'quest-key-0001'): TestResponse
    {
        return $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/xp", ['path' => 'workshop', 'quest' => self::QUEST, 'idempotency_key' => $key]);
    }

    private function finishTour(User $player): TestResponse
    {
        return $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/tutorial");
    }

    /** A player who finished the tour, picked two paths and finished a quest. */
    private function veteran(): User
    {
        $player = $this->player();
        $this->finishTour($player)->assertOk();
        $this->choose($player, 'workshop')->assertOk();
        $this->completeQuest($player)->assertOk()->assertJsonPath('replayed', false);
        $this->choose($player, 'arcane')->assertOk();
        $this->choose($player, 'workshop')->assertStatus(409);

        return $player;
    }

    public function test_reset_returns_the_paths_of_a_first_join(): void
    {
        // Arrange
        $firstJoin = $this->getJson('/api/players/'.$this->player()->uuid.'/paths')->assertOk()->json();
        $player = $this->veteran();

        // Act
        $this->reset($player)->assertOk()->assertJsonPath('scope', 'all');

        // Assert
        $this->assertSame($firstJoin, $this->getJson("/api/players/{$player->uuid}/paths")->assertOk()->json());
    }

    public function test_a_finished_quest_can_be_completed_again_after_reset_and_grants_xp_again(): void
    {
        // Arrange
        $player = $this->veteran();
        $this->reset($player)->assertOk();
        $this->choose($player, 'workshop')->assertOk();

        // Act
        $response = $this->completeQuest($player, 'quest-key-0002');

        // Assert
        $response->assertOk()->assertJsonPath('replayed', false)->assertJsonPath('paths.0.xp', 50);
    }

    public function test_a_replayed_quest_does_not_pay_its_arffs_twice(): void
    {
        // Arrange
        $player = $this->veteran();
        $money = (int) $player->fresh()->money;
        $this->reset($player)->assertOk();
        $this->choose($player, 'workshop')->assertOk();

        // Act
        $response = $this->completeQuest($player, 'quest-key-0002');

        // Assert
        $response->assertOk()->assertJsonPath('arffs', 0);
        $this->assertSame($money, (int) $player->fresh()->money);
    }

    public function test_a_quest_replayed_after_its_arffs_changed_still_grants_xp(): void
    {
        // Arrange
        $player = $this->veteran();
        PathQuest::where('key', self::QUEST)->update(['arffs' => 99]);
        $money = (int) $player->fresh()->money;
        $this->reset($player)->assertOk();
        $this->choose($player, 'workshop')->assertOk();

        // Act
        $response = $this->completeQuest($player, 'quest-key-0002');

        // Assert
        $response->assertOk()->assertJsonPath('paths.0.xp', 50)->assertJsonPath('arffs', 0);
        $this->assertSame($money, (int) $player->fresh()->money);
    }

    public function test_the_first_pick_after_reset_delivers_the_level_1_kit_again(): void
    {
        // Arrange
        $player = $this->veteran();
        PendingReward::where('user_id', $player->id)->update(['status' => PendingReward::STATUS_CLAIMED]);
        $this->reset($player)->assertOk();

        // Act
        $this->choose($player, 'workshop')->assertOk();

        // Assert
        $this->assertSame(
            [PendingReward::STATUS_CLAIMED, PendingReward::STATUS_PENDING],
            PendingReward::where('user_id', $player->id)->where('source', 'path_level')->where('label->en', 'like', 'Workshop path level 1%')->orderBy('id')->pluck('status')->all()
        );
    }

    public function test_reset_drops_path_kits_not_yet_delivered(): void
    {
        // Arrange
        $player = $this->veteran();

        // Act
        $this->reset($player)->assertOk();

        // Assert
        $this->assertSame(0, PendingReward::where('user_id', $player->id)->whereIn('source', ['path_level', 'tutorial'])->count());
    }

    public function test_the_tour_after_reset_banks_its_xp_again(): void
    {
        // Arrange
        $player = $this->veteran();
        $this->reset($player)->assertOk();

        // Act
        $this->finishTour($player)->assertOk();
        $this->choose($player, 'grower')->assertOk();

        // Assert
        $this->getJson("/api/players/{$player->uuid}/paths")->assertJsonPath('paths.2.xp', (int) config('paths.tutorial_xp'));
    }

    public function test_reset_keeps_arffs_cosmetics_purchases_and_achievements(): void
    {
        // Arrange
        $player = $this->veteran();
        UserAchievement::factory()->for($player)->create();
        Payment::factory()->for($player)->create();
        $before = [
            (int) $player->fresh()->money,
            MoneyLedgerEntry::where('user_id', $player->id)->count(),
            DB::table('cosmetic_entitlements')->where('user_id', $player->id)->count(),
            DB::table('payments')->where('user_id', $player->id)->count(),
            DB::table('user_achievements')->where('user_id', $player->id)->count(),
        ];

        // Act
        $this->reset($player)->assertOk();

        // Assert
        $this->assertSame($before, [
            (int) $player->fresh()->money,
            MoneyLedgerEntry::where('user_id', $player->id)->count(),
            DB::table('cosmetic_entitlements')->where('user_id', $player->id)->count(),
            DB::table('payments')->where('user_id', $player->id)->count(),
            DB::table('user_achievements')->where('user_id', $player->id)->count(),
        ]);
    }

    public function test_the_paths_scope_resets_paths_but_not_the_team_progression(): void
    {
        // Arrange
        $player = $this->veteran();
        $teammate = $this->player(['active_progression_id' => $player->active_progression_id]);
        $milestone = $this->milestone();
        $player->activeProgression->update(['completed_milestones' => [$milestone->id]]);

        // Act
        $this->reset($player, 'paths')->assertOk()->assertJsonPath('scope', 'paths');

        // Assert
        $this->assertSame(
            [[$milestone->id], null, 0],
            [
                Progression::findOrFail($teammate->active_progression_id)->completed_milestones,
                $player->fresh()->getAttribute('active_path'),
                DB::table('player_paths')->where('user_id', $player->id)->count(),
            ]
        );
    }

    public function test_the_paths_scope_works_for_a_player_without_an_active_progression(): void
    {
        // Arrange
        $player = $this->player(['active_progression_id' => null]);
        $this->choose($player, 'workshop')->assertOk();

        // Act
        $response = $this->reset($player, 'paths');

        // Assert
        $response->assertOk()->assertJsonPath('progression_id', null);
    }

    public function test_reset_leaves_other_players_paths_alone(): void
    {
        // Arrange
        $player = $this->veteran();
        $other = $this->player();
        $this->choose($other, 'grower')->assertOk();

        // Act
        $this->reset($player)->assertOk();

        // Assert
        $this->getJson("/api/players/{$other->uuid}/paths")->assertJsonPath('active_path', 'grower');
    }

    public function test_an_unknown_scope_is_refused(): void
    {
        $player = $this->veteran();

        $this->reset($player, 'everything')->assertUnprocessable();

        $this->assertSame('arcane', $player->fresh()->getAttribute('active_path'));
    }

    public function test_the_paths_scope_is_refused_when_the_site_does_not_allow_resets(): void
    {
        // Arrange
        config(['progression.allow_reset' => false]);
        $player = $this->veteran();

        // Act
        $response = $this->reset($player, 'paths');

        // Assert
        $response->assertForbidden();
        $this->assertSame('arcane', $player->fresh()->getAttribute('active_path'));
    }
}
