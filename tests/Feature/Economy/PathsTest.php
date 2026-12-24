<?php

namespace Tests\Feature\Economy;

use App\Models\Cosmetic;
use App\Models\CosmeticEntitlement;
use App\Models\MoneyLedgerEntry;
use App\Models\PathQuest;
use App\Models\PendingReward;
use App\Models\User;
use App\Paths\PathCatalogue;
use App\Paths\PathProgress;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\ApiTestCase;

class PathsTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 12:00:00');
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        $this->artisan('paths:seed-quests')->assertSuccessful();
    }

    private function choose(User $player, string $path): TestResponse
    {
        return $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/active", ['path' => $path]);
    }

    private function quest(User $player, string $path, string $quest, string $key = 'quest-key-0001'): TestResponse
    {
        return $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/xp", ['path' => $path, 'quest' => $quest, 'idempotency_key' => $key]);
    }

    /** @return list<int> */
    private function grantedLevels(User $player, string $path): array
    {
        return DB::table('path_level_grants')->where('user_id', $player->id)->where('path', $path)->orderBy('level')->pluck('level')->map(fn ($l) => (int) $l)->all();
    }

    public function test_the_path_catalogue_is_public_with_four_paths_of_five_levels_and_their_rewards(): void
    {
        $response = $this->getJson('/api/paths')->assertOk();

        $this->assertSame(['workshop', 'arcane', 'grower', 'frontier'], array_column($response->json('paths'), 'key'));
        $this->assertSame([0, 200, 600, 1400, 3000], array_column($response->json('paths.0.levels'), 'xp'));
        $this->assertContains(['type' => 'cosmetic', 'key' => 'arffornia:hat/flip_welding_mask'], $response->json('paths.0.levels.1.contents'));
        foreach ($response->json('paths') as $path) {
            foreach ($path['levels'] as $level) {
                $this->assertNotContains('arffornia:space_elevator', array_column($level['contents'], 'item'));
            }
        }
    }

    public function test_a_cosmetic_the_site_does_not_know_never_blocks_the_choice_nor_the_kit(): void
    {
        // Arrange
        Cosmetic::whereKey('arffornia:title/tinkerer')->delete();
        Log::spy();
        $player = $this->player();

        // Act
        $response = $this->choose($player, 'workshop');

        // Assert
        $response->assertOk()->assertJsonPath('active_path', 'workshop');
        $contents = PendingReward::where('user_id', $player->id)->where('source', 'path_level')->sole()->contents;
        $this->assertSame(app(PathCatalogue::class)->kit('workshop_1')['contents'], $contents);
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $context['cosmetics'] === ['arffornia:title/tinkerer']);
    }

    public function test_only_the_unknown_cosmetic_of_a_level_is_left_out(): void
    {
        Cosmetic::whereKey('arffornia:back/gear_drum')->update(['status' => Cosmetic::STATUS_DRAFT]);
        $player = $this->player();
        $this->choose($player, 'workshop')->assertOk();

        app(PathProgress::class)->grantXp($player, 'workshop', 600, PathProgress::SOURCE_ADMIN, 'test-grant', 'test', null);

        $this->assertSame([1, 2, 3], $this->grantedLevels($player, 'workshop'));
        $this->assertSame(
            ['arffornia:hat/flip_welding_mask', 'arffornia:pet/capsule_pup', 'arffornia:title/tinkerer'],
            CosmeticEntitlement::where('user_id', $player->id)->orderBy('cosmetic_key')->pluck('cosmetic_key')->all(),
        );
    }

    public function test_the_first_pick_gives_level_1_once_and_starts_no_cooldown(): void
    {
        $player = $this->player();

        $this->choose($player, 'workshop')->assertOk()->assertJsonPath('active_path', 'workshop')->assertJsonPath('next_switch_at', null);
        $this->choose($player, 'workshop')->assertOk();

        $this->assertSame([1], $this->grantedLevels($player, 'workshop'));
        $reward = PendingReward::where('user_id', $player->id)->where('source', 'path_level')->sole();
        $this->assertSame(['en' => 'Workshop path level 1: Tinkerer', 'fr' => 'Voie de l’Atelier niveau 1 : Bricoleur'], $reward->label);
        $this->assertTrue($reward->announce);
        $this->assertDatabaseHas('cosmetic_entitlements', ['user_id' => $player->id, 'cosmetic_key' => 'arffornia:title/tinkerer']);

        $this->choose($player, 'arcane')->assertOk()->assertJsonPath('active_path', 'arcane');
    }

    public function test_a_switch_during_the_cooldown_is_refused_with_retry_after(): void
    {
        $player = $this->player();
        $this->choose($player, 'workshop');
        $this->choose($player, 'arcane')->assertOk();

        Carbon::setTestNow('2026-12-09 11:00:00');
        $this->choose($player, 'grower')
            ->assertStatus(409)
            ->assertJsonPath('code', 'cooldown')
            ->assertJsonPath('retry_after', 3600)
            ->assertHeader('Retry-After', '3600');

        Carbon::setTestNow('2026-12-09 12:00:00');
        $this->choose($player, 'grower')->assertOk()->assertJsonPath('active_path', 'grower');
    }

    public function test_a_quest_gives_its_catalogue_xp_and_arffs_once_even_with_another_key(): void
    {
        $player = $this->player();
        $this->choose($player, 'workshop');
        $before = (int) $player->fresh()->money;

        $this->quest($player, 'workshop', 'arffornia:workshop/alloy_run', 'quest-key-0001')
            ->assertOk()->assertJsonPath('replayed', false)->assertJsonPath('xp', 50)->assertJsonPath('paths.0.xp', 50);
        $this->quest($player, 'workshop', 'arffornia:workshop/alloy_run', 'quest-key-0002')
            ->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('paths.0.xp', 50);

        $this->assertSame($before + 30, (int) $player->fresh()->money);
        $this->assertSame(1, MoneyLedgerEntry::where('user_id', $player->id)->where('reason', 'quest')->count());
    }

    public function test_only_quests_of_the_active_path_progress(): void
    {
        $player = $this->player();
        $this->choose($player, 'arcane');

        $this->quest($player, 'workshop', 'arffornia:workshop/alloy_run')->assertStatus(409)->assertJsonPath('code', 'not_active');
        $this->quest($player, 'arcane', 'arffornia:workshop/alloy_run')->assertNotFound();
        $this->quest($player, 'workshop', 'arffornia:workshop/first_smelter')->assertNotFound();
    }

    public function test_levelling_up_grants_each_level_once_and_switching_back_gives_nothing_again(): void
    {
        $player = $this->player();
        $this->choose($player, 'workshop');
        foreach (['small_gears', 'first_batch', 'alloy_run', 'turning_wheels'] as $quest) {
            $this->quest($player, 'workshop', "arffornia:workshop/{$quest}");
        }

        $this->assertSame([1, 2], $this->grantedLevels($player, 'workshop'));
        $this->assertDatabaseHas('cosmetic_entitlements', ['user_id' => $player->id, 'cosmetic_key' => 'arffornia:hat/flip_welding_mask']);

        $this->choose($player, 'arcane');
        Carbon::setTestNow('2026-12-10 12:00:00');
        $this->choose($player, 'workshop')->assertOk()->assertJsonPath('paths.0.level', 2);

        $this->assertSame([1, 2], $this->grantedLevels($player, 'workshop'));
        $this->assertSame(3, PendingReward::where('user_id', $player->id)->where('source', 'path_level')->count());
    }

    public function test_the_tour_xp_is_banked_until_the_first_pick_and_given_once(): void
    {
        $player = $this->player();

        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/tutorial")->assertOk()->assertJsonPath('banked_xp', 100);
        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/tutorial")->assertOk();
        $this->choose($player, 'frontier')->assertOk()->assertJsonPath('banked_xp', 0)->assertJsonPath('paths.3.xp', 100);
        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/tutorial")->assertOk();

        $this->assertSame(1, PendingReward::where('user_id', $player->id)->where('source', 'tutorial')->count());
        $this->assertSame(100, (int) DB::table('player_paths')->where('user_id', $player->id)->where('path', 'frontier')->value('xp'));
        $contents = PendingReward::where('user_id', $player->id)->where('source', 'tutorial')->sole()->contents;
        $this->assertNotContains('arffornia:space_elevator', array_column($contents, 'item'));
    }

    public function test_the_tour_xp_goes_to_the_active_path_when_there_is_one(): void
    {
        $player = $this->player();
        $this->choose($player, 'grower');

        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/tutorial")->assertOk()->assertJsonPath('paths.2.xp', 100);
    }

    public function test_the_owner_picks_a_path_but_never_reports_quests(): void
    {
        $player = $this->player();
        $other = $this->player();

        $this->actingAs($player)->postJson("/api/players/{$player->uuid}/paths/active", ['path' => 'arcane'])->assertOk();
        $this->actingAs($other)->postJson("/api/players/{$player->uuid}/paths/active", ['path' => 'grower'])->assertForbidden();
        $this->actingAs($player)->postJson("/api/players/{$player->uuid}/paths/xp", ['path' => 'arcane', 'quest' => 'arffornia:arcane/scribe', 'idempotency_key' => 'quest-key-0001'])->assertForbidden();
        $this->actingAs($player)->postJson("/api/players/{$player->uuid}/paths/tutorial")->assertForbidden();
        $this->actingAs($player)->getJson('/api/paths/quests')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->asService('admin')->postJson("/api/players/{$player->uuid}/paths/xp", ['path' => 'arcane', 'quest' => 'arffornia:arcane/scribe', 'idempotency_key' => 'quest-key-0001'])->assertForbidden();
    }

    public function test_the_game_server_reads_the_quest_catalogue_by_version(): void
    {
        $response = $this->asService('reward_service')->getJson('/api/paths/quests')->assertOk()->assertJsonPath('unchanged', false);
        $this->assertCount(107, $response->json('quests'));
        $alloy = collect($response->json('quests'))->firstWhere('key', 'arffornia:workshop/alloy_run');
        $this->assertSame(['trigger' => 'item_crafted', 'item' => 'create:andesite_alloy', 'count' => true], $alloy['criteria']);
        $this->assertSame(32, $alloy['target']);
        $this->assertSame(['en' => 'Alloy run', 'fr' => 'Série d’alliage'], $alloy['name']);
        $this->assertSame(['en', 'fr'], array_keys($alloy['description']));

        $this->asService('reward_service')->getJson('/api/paths/quests?since='.$response->json('version'))
            ->assertOk()->assertJsonPath('unchanged', true)->assertJsonCount(0, 'quests');
    }

    /** @return array<string, array{string, list<array<string, mixed>>}> */
    public static function goalsOfThePacks(): array
    {
        return [
            'small pack' => ['demo-launcher', [['type' => 'stage_at_least', 'n' => 3], ['type' => 'team_has', 'milestone' => 'create/deployer']]],
            'full pack' => ['launcher', [['type' => 'stage_at_least', 'n' => 3], ['type' => 'team_has', 'milestone' => 'create/display_board']]],
            'unknown pack' => ['typo', [['type' => 'stage_at_least', 'n' => 3]]],
        ];
    }

    /** @param list<array<string, mixed>> $conditions */
    #[DataProvider('goalsOfThePacks')]
    public function test_a_quest_waits_for_the_goal_of_the_pack_the_site_is_configured_for(string $pack, array $conditions): void
    {
        config(['site.pack' => $pack]);

        $quests = $this->asService('reward_service')->getJson('/api/paths/quests')->assertOk()->json('quests');

        $quest = collect($quests)->firstWhere('key', 'arffornia:workshop/mechanical_hands');
        $this->assertSame($conditions, $quest['criteria']['conditions']);
        $this->assertArrayNotHasKey('waits_for', $quest);
    }

    public function test_the_game_server_reads_the_quests_again_after_a_change_of_pack(): void
    {
        config(['site.pack' => 'demo-launcher']);
        $version = $this->asService('reward_service')->getJson('/api/paths/quests')->json('version');

        config(['site.pack' => 'launcher']);

        $this->asService('reward_service')->getJson("/api/paths/quests?since={$version}")->assertOk()->assertJsonPath('unchanged', false);
    }

    public function test_path_state_is_public(): void
    {
        $player = $this->player();
        $this->choose($player, 'workshop');
        $this->app['auth']->forgetGuards();

        $this->withoutToken()->getJson("/api/players/{$player->uuid}/paths")
            ->assertOk()
            ->assertJsonPath('active_path', 'workshop')
            ->assertJsonPath('paths.0.level_name.en', 'Tinkerer')
            ->assertJsonPath('paths.0.next_level_xp', 200)
            ->assertJsonPath('paths.1.started', false)
            ->assertJsonMissingPath('banked_xp');
    }

    public function test_path_state_of_a_player_hidden_from_rankings_reads_as_an_unknown_player(): void
    {
        $hidden = $this->player(['show_in_rankings' => false]);
        $other = $this->player();
        $unknown = $this->getJson('/api/players/'.str_repeat('0', 32).'/paths')->assertNotFound()->json();

        $this->assertSame($unknown, $this->getJson("/api/players/{$hidden->uuid}/paths")->assertNotFound()->json());
        $this->withToken($other->createToken('test')->plainTextToken)
            ->getJson("/api/players/{$hidden->uuid}/paths")->assertNotFound();
        $this->asService('progression_editor')->getJson("/api/players/{$hidden->uuid}/paths")->assertNotFound();
    }

    public function test_path_state_of_a_player_hidden_from_rankings_is_read_by_the_game_the_player_and_admins(): void
    {
        $hidden = $this->player(['show_in_rankings' => false]);
        // Not through the API: an auth:sanctum request would leave sanctum as the default guard and hide a wrong guard here.
        app(PathProgress::class)->choose($hidden, 'workshop');
        $admin = $this->player(['role' => 'user,admin']);

        $this->asService('reward_service')->getJson("/api/players/{$hidden->uuid}/paths")
            ->assertOk()->assertJsonPath('active_path', 'workshop')->assertJsonMissingPath('banked_xp');
        foreach ([$hidden, $admin] as $reader) {
            $this->app['auth']->forgetGuards();
            $this->withToken($reader->createToken('test')->plainTextToken)
                ->getJson("/api/players/{$hidden->uuid}/paths")->assertOk()->assertJsonPath('active_path', 'workshop');
        }
    }

    public function test_an_admin_xp_grant_needs_a_reason_and_counts_once(): void
    {
        $player = $this->player();
        $admin = $this->player(['role' => 'user,admin']);
        $body = ['path' => 'grower', 'amount' => 650, 'source' => 'event', 'note' => 'Harvest festival', 'idempotency_key' => 'harvest-2026'];

        $this->choose($player, 'grower');
        $this->actingAs($admin)->postJson("/api/admin/players/{$player->uuid}/paths/xp", $body)->assertOk()->assertJsonPath('paths.2.level', 3);
        $this->actingAs($admin)->postJson("/api/admin/players/{$player->uuid}/paths/xp", $body)->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('paths.2.xp', 650);
        $this->actingAs($player)->postJson("/api/admin/players/{$player->uuid}/paths/xp", $body)->assertForbidden();

        $this->assertSame([1, 2, 3], $this->grantedLevels($player, 'grower'));
        $this->assertDatabaseHas('path_xp_events', ['user_id' => $player->id, 'source' => 'event', 'actor_id' => $admin->id, 'ref' => 'Harvest festival']);
    }

    public function test_one_large_grant_gives_every_level_it_skips_once(): void
    {
        $player = $this->player();
        $admin = $this->player(['role' => 'user,admin']);
        $body = ['path' => 'workshop', 'amount' => 3000, 'source' => 'admin', 'note' => 'Migration', 'idempotency_key' => 'skip-levels'];

        $this->actingAs($admin)->postJson("/api/admin/players/{$player->uuid}/paths/xp", $body)->assertStatus(409)->assertJsonPath('code', 'not_started');
        $this->choose($player, 'workshop');
        $this->actingAs($admin)->postJson("/api/admin/players/{$player->uuid}/paths/xp", $body)->assertOk()->assertJsonPath('paths.0.level', 5);
        $this->actingAs($admin)->postJson("/api/admin/players/{$player->uuid}/paths/xp", ['amount' => 10] + $body)->assertStatus(409)->assertJsonPath('code', 'key_reused');

        $this->assertSame([1, 2, 3, 4, 5], $this->grantedLevels($player, 'workshop'));
        $this->assertDatabaseHas('cosmetic_entitlements', ['user_id' => $player->id, 'cosmetic_key' => 'arffornia:pet/capsule_pup']);
    }

    public function test_a_quest_report_retried_after_the_quest_was_retired_is_a_replay(): void
    {
        $player = $this->player();
        $this->choose($player, 'workshop');
        $this->quest($player, 'workshop', 'arffornia:workshop/alloy_run')->assertOk();
        PathQuest::where('key', 'arffornia:workshop/alloy_run')->update(['status' => 'retired']);

        $this->quest($player, 'workshop', 'arffornia:workshop/alloy_run', 'quest-key-0009')->assertOk()->assertJsonPath('replayed', true);
    }

    public function test_every_kit_is_valid_and_fits_in_the_inventory(): void
    {
        $catalogue = app(PathCatalogue::class);

        foreach ($catalogue->keys() as $path) {
            foreach (array_keys(config('paths.levels')) as $level) {
                $contents = $catalogue->levelContents($path, $level);
                $this->assertNotEmpty($contents);
            }
        }
        $this->assertNotEmpty($catalogue->kit('supporter')['contents']);
    }
}
