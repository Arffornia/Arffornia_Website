<?php

namespace Tests\Feature\Economy;

use App\Models\PendingReward;
use App\Models\User;
use App\Paths\PathCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\ApiTestCase;

/** The first evening of spec 033: the tour, a path, two early quests, level 2, and each kit delivered exactly once. */
class FirstEveningTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        $this->artisan('paths:seed-quests')->assertSuccessful();
    }

    /** @return array<string, array{0: string, 1: list<string>}> path => two early quests open from the start */
    public static function firstEvenings(): array
    {
        return [
            'workshop' => ['workshop', ['small_gears', 'first_batch']],
            'arcane' => ['arcane', ['first_grimoire', 'dowser']],
            'grower' => ['grower', ['straw', 'hot_pan']],
            'frontier' => ['frontier', ['a_night_away', 'fair_trade']],
        ];
    }

    private function choose(User $player, string $path): TestResponse
    {
        return $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/active", ['path' => $path]);
    }

    private function quest(User $player, string $path, string $quest): TestResponse
    {
        return $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/xp", [
            'path' => $path, 'quest' => "arffornia:{$path}/{$quest}", 'idempotency_key' => "first-evening-{$quest}",
        ]);
    }

    /** @return list<array<string, mixed>> the path kits the game server is offered */
    private function offeredKits(User $player): array
    {
        $rewards = $this->asService('reward_service')->getJson("/api/rewards/pending?player_uuid={$player->uuid}")->assertOk()->json('rewards');

        return array_values(array_filter($rewards, fn (array $reward) => $reward['source'] === 'path_level'));
    }

    private function claim(User $player, int $reward, string $key): TestResponse
    {
        return $this->asService('reward_service')->postJson("/api/rewards/{$reward}/claim", ['player_uuid' => $player->uuid], ['Idempotency-Key' => $key]);
    }

    /** @param list<string> $quests */
    #[DataProvider('firstEvenings')]
    public function test_the_tour_and_two_early_quests_reach_level_2_with_both_kits(string $path, array $quests): void
    {
        $player = $this->player();
        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/tutorial")->assertOk();
        $this->choose($player, $path)->assertOk();

        foreach ($quests as $quest) {
            $this->quest($player, $path, $quest)->assertOk();
        }

        $catalogue = app(PathCatalogue::class);
        $this->assertSame([$catalogue->levelContents($path, 1), $catalogue->levelContents($path, 2)], array_column($this->offeredKits($player), 'contents'));
    }

    public function test_a_kit_is_delivered_once_whatever_the_game_server_retries(): void
    {
        // Arrange
        $player = $this->player();
        $this->choose($player, 'workshop')->assertOk();
        $kit = $this->offeredKits($player)[0]['id'];

        // Act
        $first = $this->claim($player, $kit, 'claim-key-0000000001');
        $retry = $this->claim($player, $kit, 'claim-key-0000000001');
        $other = $this->claim($player, $kit, 'claim-key-0000000002');
        $this->choose($player, 'workshop')->assertOk();

        // Assert
        $first->assertOk()->assertJsonPath('status', 'claimed');
        $retry->assertOk()->assertJsonPath('status', 'replayed');
        $other->assertStatus(409);
        $this->assertSame([], $this->offeredKits($player));
        $this->assertSame(1, PendingReward::where('user_id', $player->id)->where('source', 'path_level')->count());
    }

    public function test_a_kit_nobody_claims_is_offered_again_unchanged(): void
    {
        $player = $this->player();
        $this->choose($player, 'grower')->assertOk();
        $offered = $this->offeredKits($player);

        // A kit the mod cannot give is never claimed: the server sees no refusal, only the next read.
        $this->assertCount(1, $offered);
        $this->assertSame($offered, $this->offeredKits($player));
    }

    public function test_a_second_account_cannot_claim_the_kit_of_the_first(): void
    {
        $player = $this->player();
        $second = $this->player();
        $this->choose($player, 'arcane')->assertOk();
        $kit = $this->offeredKits($player)[0]['id'];

        $this->claim($second, $kit, 'claim-key-0000000001')->assertNotFound();

        $this->assertCount(1, $this->offeredKits($player));
    }

    public function test_a_kit_with_an_unknown_entry_is_never_queued(): void
    {
        // Arrange
        $this->app->instance(PathCatalogue::class, new class extends PathCatalogue
        {
            public function levelContents(string $path, int $level): array
            {
                return [['type' => 'spell', 'id' => 'fireball']];
            }
        });
        $player = $this->player();

        // Act
        $response = $this->choose($player, 'arcane');

        // Assert
        $response->assertStatus(422);
        $this->assertSame([], $this->offeredKits($player));
        $this->assertNull($player->fresh()->getAttribute('active_path'));
        $this->assertSame(0, DB::table('path_level_grants')->where('user_id', $player->id)->count());
    }

    public function test_an_unknown_quest_gives_nothing(): void
    {
        $player = $this->player();
        $this->choose($player, 'workshop')->assertOk();

        $this->quest($player, 'workshop', 'free_diamonds')->assertNotFound();

        $this->getJson("/api/players/{$player->uuid}/paths")->assertJsonPath('paths.0.xp', 0);
    }
}
