<?php

namespace Tests\Feature\Contracts;

use App\Contracts\ContractEngine;
use App\Models\PendingReward;
use App\Models\User;
use App\Paths\PathProgress;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

class ContractDeliveryTest extends ContractTestCase
{
    /** @var list<User> */
    private array $players;

    protected function setUp(): void
    {
        parent::setUp();
        $this->players = $this->activePlayers(3);
        $this->runAt('2026-12-14 18:00');
    }

    private function complete(): void
    {
        array_map(fn (User $player) => $this->bring($player, 5), $this->players);
        foreach (['14', '15', '16'] as $day) {
            $this->runAt("2026-12-{$day} 20:00");
        }
    }

    private function rewards(User $player): int
    {
        return PendingReward::where('user_id', $player->id)->where('source', 'contract')->count();
    }

    public function test_a_delivery_is_counted_and_answers_the_contract(): void
    {
        $delivery = $this->delivery($this->players[0], 2);

        $this->send($delivery)->assertOk()
            ->assertJsonPath('results', [['id' => $delivery['id'], 'replayed' => false, 'accepted' => 2, 'returned' => 0, 'reason' => null, 'player_crates' => 2]])
            ->assertJsonPath('contract.delivered', 2)
            ->assertJsonPath('contract.players', 1);
    }

    public function test_a_retried_request_counts_once_and_gets_the_same_answer(): void
    {
        $delivery = $this->delivery($this->players[0], 11);
        $first = $this->send($delivery)->assertOk()->json('results.0');

        $this->travelToParis('2026-12-18 12:00');
        $again = $this->send($delivery)->assertOk()->json('results.0');

        $this->assertSame([8, 3, 'share_limit'], [$first['accepted'], $first['returned'], $first['reason']]);
        $this->assertSame([...$first, 'replayed' => true], $again);
        $this->assertSame(8, $this->live()->delivered);
    }

    public function test_a_retry_that_mixes_old_and_new_deliveries_counts_only_the_new_one(): void
    {
        $old = $this->delivery($this->players[0], 2);
        $this->send($old)->assertOk();

        $response = $this->send($old, $this->delivery($this->players[0], 1))->assertOk();

        $this->assertSame([true, false], array_column($response->json('results'), 'replayed'));
        $this->assertSame(3, $response->json('results.1.player_crates'));
        $this->assertSame(3, $this->live()->delivered);
    }

    public function test_one_player_alone_never_finishes_whatever_the_day(): void
    {
        [$player] = $this->players;
        $this->bring($player, 15)->assertJsonPath('results.0.accepted', 8);

        $this->runAt('2026-12-20 21:00');
        $this->bring($player, 7)->assertJsonPath('results.0.accepted', 0)->assertJsonPath('results.0.reason', 'share_limit');

        $this->assertSame(['open', 8], [$this->live()->status, $this->live()->lifted]);
    }

    public function test_two_players_are_enough_when_the_others_are_away(): void
    {
        [$first, $second] = $this->players;

        $this->bring($first, 8)->assertJsonPath('results.0.accepted', 8);
        $this->bring($second, 7)->assertJsonPath('contract.goal_covered', true);
        $this->runAt('2026-12-16 20:00');

        $this->assertSame('completed', $this->live()->status);
        $this->assertSame([1, 1], [$this->rewards($first), $this->rewards($second)]);
    }

    public function test_one_crate_earns_the_whole_reward_once(): void
    {
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        [$player, $second, $third] = $this->players;
        app(PathProgress::class)->choose($player, 'workshop');
        $money = $player->fresh()->money;
        $this->bring($player, 1);
        $this->bring($second, 5);
        $this->bring($third, 5);
        $this->travelToParis('2026-12-17 21:00');
        $this->bring($second, 3);
        $this->bring($third, 1);
        $this->assertSame(0, $this->rewards($player));

        $this->runAt('2026-12-18 20:00');
        $this->runAt('2026-12-18 20:01');

        $reward = PendingReward::where('user_id', $player->id)->where('source', 'contract')->sole();
        $this->assertSame([['type' => 'currency', 'amount' => 150], ['type' => 'item', 'item' => 'minecraft:orange_glazed_terracotta', 'count' => 32]], $reward->contents);
        $this->assertSame('Contrat orbital : Du pain pour l’équipage', $reward->label['fr']);
        $this->assertSame($money + 150, $player->fresh()->money);
        $this->assertSame(100, (int) DB::table('path_xp_events')->where('user_id', $player->id)->where('source', 'contract')->sum('delta'));
        $this->assertSame(0, DB::table('path_xp_events')->where('user_id', $second->id)->count());
    }

    public function test_a_first_crate_after_the_goal_is_paid_at_once_and_a_second_one_goes_back(): void
    {
        $this->complete();
        $late = $this->player();

        $this->bring($late, 2)->assertJsonPath('results.0.accepted', 1)->assertJsonPath('results.0.returned', 1);
        $this->assertSame(1, $this->rewards($late));

        $this->bring($late, 1)->assertJsonPath('results.0.accepted', 0)->assertJsonPath('results.0.reason', 'goal_covered');
        $this->assertSame(1, $this->rewards($late));
    }

    public function test_a_crate_brought_before_the_contract_closed_and_sent_after_still_earns_the_reward(): void
    {
        $late = $this->player();
        $inTime = $this->delivery($late, 2);
        $this->complete();
        app(ContractEngine::class)->openNow('spare_gears', 3);
        $this->travelToParis('2026-12-22 12:00');

        $this->send($inTime)->assertOk()->assertJsonPath('results.0.accepted', 1);
        $this->bring($this->player(), 1, ['contract_id' => $inTime['contract_id']])
            ->assertJsonPath('results.0.accepted', 0)->assertJsonPath('results.0.reason', 'contract_closed');

        $this->assertSame(1, $this->rewards($late));
    }

    public function test_unknown_players_and_contracts_get_every_crate_back(): void
    {
        $stranger = new User(['uuid' => str_repeat('a', 32)]);

        $this->bring($stranger, 2)->assertJsonPath('results.0.returned', 2)->assertJsonPath('results.0.reason', 'unknown_player');
        $this->bring($this->players[0], 2, ['contract_id' => 9999])->assertJsonPath('results.0.reason', 'unknown_contract');
        $this->assertSame(0, $this->live()->delivered);
    }

    public function test_a_delivery_goes_to_the_oldest_account_of_the_player(): void
    {
        if (Schema::hasIndex('users', ['uuid'], 'unique')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropUnique(['uuid']));
        }
        $oldest = $this->players[0];
        $newest = $this->player(['uuid' => $oldest->uuid]);
        // On Postgres an updated row moves to the end of the table, so an unordered read returns it last.
        DB::table('users')->where('id', $oldest->id)->update(['name' => 'Oldest']);
        DB::table('users')->where('id', $newest->id)->update(['name' => 'Newest']);

        $this->bring($oldest, 2)->assertJsonPath('results.0.accepted', 2);

        $this->assertDatabaseHas('orbital_contract_players', ['user_id' => $oldest->id, 'crates' => 2]);
        $this->assertDatabaseMissing('orbital_contract_players', ['user_id' => $newest->id]);
    }

    public function test_a_delivery_never_touches_a_progression_even_with_a_milestones_own_item(): void
    {
        $tables = ['progressions', 'progression_milestones', 'progression_deliveries', 'progression_events', 'milestone_user'];
        $milestone = $this->milestone();
        DB::table('milestone_requirements')->insert(['milestone_id' => $milestone->id, 'item_id' => 'minecraft:bread', 'display_name' => 'Bread', 'amount' => 16, 'created_at' => now(), 'updated_at' => now()]);
        $read = fn () => array_map(fn (string $table) => DB::table($table)->get()->toJson(), $tables);
        $before = $read();

        $this->complete();

        $this->assertSame('completed', $this->live()->status);
        $this->assertSame($before, $read());
    }

    public function test_one_failing_payout_does_not_hold_the_others_and_is_tried_again(): void
    {
        [$broken, $fine] = $this->players;
        $fail = true;
        PendingReward::creating(function (PendingReward $reward) use ($broken, &$fail) {
            throw_if($fail && $reward->user_id === $broken->id, \RuntimeException::class, 'ledger down');
        });

        $this->complete();
        $this->assertSame([0, 1], [$this->rewards($broken), $this->rewards($fine)]);

        $fail = false;
        $this->artisan('contracts:advance')->assertSuccessful();
        $this->assertSame([1, 1], [$this->rewards($broken), $this->rewards($fine)]);
    }

    public function test_a_refused_path_xp_leaves_the_rest_of_the_reward(): void
    {
        [$player] = $this->players;
        $player->forceFill(['active_path' => 'workshop'])->save();

        $this->complete();

        $this->assertSame(1, $this->rewards($player));
        $this->assertSame(0, DB::table('path_xp_events')->count());
        $this->assertDatabaseMissing('orbital_contract_players', ['user_id' => $player->id, 'rewarded_at' => null]);
    }

    public function test_a_second_crate_or_a_very_late_one_does_not_enter_a_closed_contract(): void
    {
        [$player, $second] = $this->players;
        $this->bring($player, 1);
        [$again, $veryLate] = [$this->delivery($player, 1), $this->delivery($second, 1)];
        app(ContractEngine::class)->closeNow();

        $this->send($again)->assertJsonPath('results.0.reason', 'contract_closed');
        $this->travelToParis('2026-12-29 12:00');
        $this->send($veryLate)->assertJsonPath('results.0.accepted', 0)->assertJsonPath('results.0.reason', 'contract_closed');
        $this->assertSame(0, $this->rewards($second));
    }

    public function test_a_delivery_after_the_evening_does_not_leave_with_that_evenings_lift(): void
    {
        $this->bring($this->players[0], 2);
        $this->travelToParis('2026-12-14 20:05');

        $this->bring($this->players[1], 2)->assertJsonPath('contract.lifted', 2)->assertJsonPath('contract.hold', 2);
    }

    public function test_a_player_account_never_delivers_whatever_its_role(): void
    {
        $delivery = $this->delivery($this->players[0], 1);
        $this->players[0]->forceFill(['role' => 'user,reward_service'])->save();

        $this->actingAs($this->players[0], 'sanctum')->postJson('/api/contracts/deliveries', ['deliveries' => [$delivery]])->assertForbidden();
    }

    public function test_a_call_holds_a_hundred_deliveries_each_with_its_own_id(): void
    {
        $delivery = $this->delivery($this->players[0], 1);

        $this->send(...array_map(fn () => $this->delivery($this->players[0], 1), range(1, 101)))->assertUnprocessable();
        $this->send($delivery, [...$delivery, 'id' => strtoupper($delivery['id'])])->assertUnprocessable();
        $this->send($delivery)->assertOk();
        $this->send([...$delivery, 'id' => strtoupper($delivery['id'])])->assertOk()->assertJsonPath('results.0.replayed', true);
    }

    public function test_the_public_json_shape_is_the_documented_one(): void
    {
        $this->bring($this->players[0], 3);
        $open = $this->getJson('/api/contracts/current')->assertOk()->json();
        $this->assertSame([
            'contract' => [
                'id' => $this->live()->id, 'key' => 'crew_bread', 'status' => 'open',
                'criteria' => ['trigger' => 'item_crafted', 'item' => 'minecraft:bread', 'count' => true], 'target' => 16,
                'icon' => 'minecraft:bread', 'task' => $this->live()->task,
                'name' => $this->live()->name, 'brief' => $this->live()->brief,
                'goal' => 15, 'delivered' => 3, 'lifted' => 0, 'hold' => 3, 'goal_covered' => false, 'players' => 1,
                'opened_at' => '2026-12-14T17:00:00Z', 'completed_at' => null, 'next_lift_at' => '2026-12-14T19:00:00Z', 'lift_max' => 5,
                'share_max' => 8,
                'reward' => ['contents' => [['type' => 'currency', 'amount' => 150], ['type' => 'item', 'item' => 'minecraft:orange_glazed_terracotta', 'count' => 32]], 'path_xp' => 100],
            ],
            'next_opening_at' => '2026-12-21T17:00:00Z',
        ], $open);

        $this->travelToParis('2026-12-17 20:00');
        $this->getJson('/api/contracts/current')->assertJsonPath('contract.share_max', 8)->assertJsonPath('contract.next_lift_at', '2026-12-18T19:00:00Z');

        $this->live()->update(['status' => 'completed', 'delivered' => 17, 'lifted' => 17, 'completed_at' => now()]);
        $this->getJson('/api/contracts/current')->assertJsonPath('contract.next_lift_at', null)->assertJsonPath('contract.share_max', null)->assertJsonPath('contract.lifted', 15)
            ->assertJsonPath('contract.goal_covered', true)->assertJsonPath('contract.completed_at', '2026-12-17T19:00:00Z');

        app(ContractEngine::class)->closeNow();
        $this->getJson('/api/contracts/current')->assertExactJson(['contract' => null, 'next_opening_at' => '2026-12-21T17:00:00Z']);
    }

    public function test_the_public_state_holds_counts_and_no_player(): void
    {
        $this->bring($this->players[0], 3);

        $response = $this->getJson('/api/contracts/current')->assertOk()
            ->assertJsonPath('contract.criteria.item', 'minecraft:bread')
            ->assertJsonPath('contract.hold', 3)
            ->assertJsonPath('contract.share_max', 8)
            ->assertJsonPath('contract.next_lift_at', '2026-12-14T19:00:00Z')
            ->assertJsonPath('next_opening_at', '2026-12-21T17:00:00Z');

        $this->assertStringNotContainsString($this->players[0]->uuid, $response->getContent());
        $this->assertStringNotContainsString(json_encode($this->players[0]->name), $response->getContent());
    }

    public function test_the_public_state_adds_up_what_several_players_brought(): void
    {
        $this->bring($this->players[0], 3);
        $this->bring($this->players[1], 2);

        $contract = $this->getJson('/api/contracts/current')->assertOk()->json('contract');

        $this->assertSame([5, 2], [$contract['delivered'], $contract['players']]);
        $this->assertEmpty(array_intersect(['user_id', 'player_uuid', 'deliveries', 'player_crates'], array_keys($contract)));
    }

    #[DataProvider('callers')]
    public function test_only_the_game_server_delivers(?string $roles, int $status): void
    {
        $delivery = $this->delivery($this->players[0], 1);
        $request = $roles === null ? $this : $this->asService($roles);

        $request->postJson('/api/contracts/deliveries', ['deliveries' => [$delivery]])->assertStatus($status);
    }

    /** @return array<string, array{string|null, int}> */
    public static function callers(): array
    {
        return ['nobody' => [null, 401], 'the vote service' => ['nuvotifier_service', 403], 'the game server' => ['progression_editor,reward_service', 200]];
    }

    #[DataProvider('malformed')]
    public function test_a_malformed_delivery_refuses_the_request_and_counts_nothing(array $change): void
    {
        $this->send($this->delivery($this->players[0], 1), $this->delivery($this->players[1], 1, $change))->assertUnprocessable();

        $this->assertSame(0, $this->live()->delivered);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function malformed(): array
    {
        return [
            'no crate' => [['crates' => 0]],
            'more than an inventory' => [['crates' => 257]],
            'an id that is not a uuid' => [['id' => 'abc']],
            'a dashed player uuid' => [['player_uuid' => '069a79f4-44e9-4726-a5be-fca90e38aaf5']],
            'a time in seconds' => [['occurred_at' => 1797000000]],
        ];
    }

    public function test_every_route_answers_404_with_a_code_while_the_feature_is_off(): void
    {
        config(['contracts.enabled' => false]);

        $this->getJson('/api/contracts/current')->assertNotFound()->assertJsonPath('code', 'feature_off');
        $this->send($this->delivery($this->players[0], 1))->assertNotFound()->assertJsonPath('code', 'feature_off');
        $this->assertFalse((require config_path('contracts.php'))['enabled']);
    }
}
