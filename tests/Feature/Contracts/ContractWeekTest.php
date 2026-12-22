<?php

namespace Tests\Feature\Contracts;

use App\Contracts\ContractEngine;
use App\Models\OrbitalContract;
use App\Models\PendingReward;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class ContractWeekTest extends ContractTestCase
{
    #[DataProvider('populations')]
    public function test_monday_opens_a_contract_sized_for_the_active_players(int $active, int $goal): void
    {
        $this->activePlayers($active);
        $this->activePlayers(1, seconds: 1799);

        $this->runAt('2026-12-14 17:59');
        $this->assertSame(0, OrbitalContract::count());
        $this->runAt('2026-12-14 18:00');
        $this->runAt('2026-12-14 18:01');

        $contract = $this->live();
        $this->assertSame([$active, $goal, 'crew_bread'], [$contract->active_players, $contract->goal, $contract->key]);
        $this->assertSame(1, OrbitalContract::count());
    }

    /** @return array<string, array{int, int}> */
    public static function populations(): array
    {
        return ['one player' => [1, 15], 'three players' => [3, 15], 'twenty players' => [20, 100]];
    }

    public function test_nobody_active_opens_nothing_until_the_next_monday(): void
    {
        $this->runAt('2026-12-14 18:00');
        $this->activePlayers(3);
        $this->runAt('2026-12-15 12:00');
        $this->assertSame(0, OrbitalContract::count());

        $this->runAt('2026-12-21 17:59');
        $this->play($this->player(), 1800);
        $this->runAt('2026-12-21 18:00');

        $this->assertSame('open', $this->live()->status);
        $this->assertSame(['empty', 'opened'], DB::table('orbital_contract_weeks')->orderBy('week')->pluck('outcome')->all());
    }

    public function test_playtime_adds_up_over_seven_days_and_older_days_do_not_count(): void
    {
        $regular = $this->player();
        $this->play($regular, 900, '2026-12-08');
        $this->play($regular, 900, '2026-12-14');
        $gone = $this->player();
        $this->play($gone, 1800, '2026-12-07');

        $this->assertSame(1, app(ContractEngine::class)->activePlayers());
    }

    public function test_turning_the_feature_on_late_in_the_week_waits_for_monday(): void
    {
        $this->activePlayers(3);

        $this->runAt('2026-12-16 18:00');

        $this->assertSame(0, OrbitalContract::count());
    }

    public function test_an_evening_lifts_a_third_at_most_and_the_goal_takes_three_evenings(): void
    {
        $players = $this->activePlayers(5);
        $this->runAt('2026-12-14 18:00');
        foreach ($players as $player) {
            $this->bring($player, 5);
        }

        $lifted = [];
        foreach (['14 19:59', '14 20:00', '14 23:00', '15 20:00', '16 20:00'] as $time) {
            $this->runAt("2026-12-{$time}");
            $lifted[] = $this->live()->lifted;
        }

        $this->assertSame([0, 9, 9, 18, 25], $lifted);
        $this->assertSame('completed', $this->live()->status);
        $this->assertSame([9, 9, 7], DB::table('orbital_contract_lifts')->orderBy('id')->pluck('crates')->map(fn ($c) => (int) $c)->all());
    }

    public function test_evenings_missed_by_the_site_are_lifted_one_by_one_at_the_next_run(): void
    {
        $players = $this->activePlayers(3);
        $this->runAt('2026-12-14 18:00');
        array_map(fn ($player) => $this->bring($player, 5), $players);

        $this->runAt('2026-12-16 12:00');

        $this->assertSame(10, $this->live()->lifted);
        $this->assertSame(['2026-12-14', '2026-12-15'], DB::table('orbital_contract_lifts')->orderBy('id')->pluck('lift_on')->map(fn ($d) => substr((string) $d, 0, 10))->all());
    }

    public function test_a_contract_that_misses_monday_stays_open_and_its_goal_only_shrinks(): void
    {
        $this->activePlayers(20);
        $this->runAt('2026-12-14 18:00');

        $this->travelToParis('2026-12-21 12:00');
        $this->activePlayers(4);
        $this->runAt('2026-12-21 18:00');
        $this->assertSame([20, 'open'], [$this->live()->goal, $this->live()->status]);

        $this->travelToParis('2026-12-28 12:00');
        $this->activePlayers(30);
        $this->runAt('2026-12-28 18:00');
        $this->assertSame(20, $this->live()->goal);
        $this->assertSame(1, OrbitalContract::count());
    }

    public function test_a_covered_goal_sends_its_hold_up_on_monday_pays_and_opens_the_next_contract(): void
    {
        $players = $this->activePlayers(3);
        $this->runAt('2026-12-14 18:00');
        $first = $this->live();
        $this->travelToParis('2026-12-20 21:00');
        array_map(fn ($player) => $this->bring($player, 5), $players);
        $this->play($players[0], 1800, '2026-12-20');

        $this->runAt('2026-12-21 18:00');

        $first->refresh();
        $this->assertSame(['closed', 15], [$first->status, $first->lifted]);
        $this->assertNotNull($first->completed_at);
        $this->assertSame(3, PendingReward::where('source', 'contract')->count());
        $this->assertSame('station_windows', $this->live()->key);
    }

    public function test_crates_brought_before_monday_and_sent_after_still_open_the_next_contract(): void
    {
        [$first, $second, $third] = $this->activePlayers(3);
        $this->runAt('2026-12-14 18:00');
        $this->travelToParis('2026-12-20 12:00');
        array_map(fn ($player) => $this->play($player, 1800), [$first, $second, $third]);
        $this->bring($first, 5);
        $this->bring($second, 5);
        $late = $this->delivery($third, 5);
        $this->runAt('2026-12-21 18:00');
        $this->assertSame('crew_bread', $this->live()->key);

        $this->travelToParis('2026-12-21 18:02');
        $this->send($late)->assertOk()->assertJsonPath('results.0.accepted', 5)->assertJsonPath('contract.key', 'station_windows');

        $this->assertSame(3, PendingReward::where('source', 'contract')->count());
        $this->assertSame(['opened', 'opened'], DB::table('orbital_contract_weeks')->pluck('outcome')->all());
    }

    public function test_crates_sent_sooner_but_brought_later_do_not_cost_the_week(): void
    {
        [$first, $second, $late] = $this->activePlayers(3);
        $this->runAt('2026-12-14 18:00');
        $this->travelToParis('2026-12-21 12:00');
        array_map(fn ($player) => $this->play($player, 1800), [$first, $second, $late]);
        $this->bring($first, 5);
        $this->bring($second, 5);
        $inTime = $this->delivery($late, 5);
        $this->runAt('2026-12-21 18:00');
        $this->travelToParis('2026-12-21 18:01');
        $this->bring($this->player(), 5);

        $this->travelToParis('2026-12-21 18:04');
        $this->send($inTime)->assertJsonPath('results.0.reason', 'goal_covered')->assertJsonPath('contract.key', 'station_windows');
    }

    public function test_crates_brought_after_monday_wait_for_the_next_one(): void
    {
        $players = $this->activePlayers(3);
        $this->runAt('2026-12-14 18:00');
        $this->travelToParis('2026-12-21 12:00');
        array_map(fn ($player) => $this->play($player, 1800), $players);
        $this->runAt('2026-12-21 18:00');
        $this->travelToParis('2026-12-21 18:30');
        array_map(fn ($player) => $this->bring($player, 5), $players);

        $this->runAt('2026-12-21 18:31');

        $this->assertSame('crew_bread', $this->live()->key);
    }

    public function test_a_late_first_run_opens_the_week_with_its_usual_share_limit(): void
    {
        $this->activePlayers(3);

        $this->runAt('2026-12-15 20:30');

        $this->assertSame('2026-12-17 19:00:00', $this->live()->share_until->toDateTimeString());
    }

    public function test_a_late_run_lifts_up_to_monday_then_opens_the_next_contract(): void
    {
        $players = $this->activePlayers(3);
        $this->runAt('2026-12-14 18:00');
        $first = $this->live();
        $this->travelToParis('2026-12-18 21:00');
        array_map(fn ($player) => $this->bring($player, 5), $players);
        $this->play($players[0], 1800);

        $this->runAt('2026-12-22 21:00');

        $this->assertSame(['2026-12-19' => 5, '2026-12-20' => 5, '2026-12-21' => 5], DB::table('orbital_contract_lifts')->where('contract_id', $first->id)->orderBy('id')->get()
            ->mapWithKeys(fn ($lift) => [substr((string) $lift->lift_on, 0, 10) => (int) $lift->crates])->all());
        $this->assertSame(['station_windows', 0], [$this->live()->key, $this->live()->lifted]);
    }

    public function test_an_evening_with_an_empty_hold_is_not_made_up_later(): void
    {
        $players = $this->activePlayers(3);
        $this->runAt('2026-12-14 18:00');
        $this->runAt('2026-12-15 20:00');
        array_map(fn ($player) => $this->bring($player, 5), $players);

        $this->runAt('2026-12-16 20:00');

        $this->assertSame(5, $this->live()->lifted);
    }

    public function test_a_monday_without_active_players_leaves_the_goal_alone(): void
    {
        $this->activePlayers(20);
        $this->runAt('2026-12-14 18:00');

        $this->runAt('2026-12-28 18:00');

        $this->assertSame([100, 'open'], [$this->live()->goal, $this->live()->status]);
    }

    public function test_the_catalogue_starts_again_after_its_last_entry(): void
    {
        $engine = app(ContractEngine::class);
        $engine->openNow('filter_charcoal', 3);
        $engine->closeNow();
        $this->activePlayers(3);

        $this->runAt('2026-12-14 18:00');

        $this->assertSame('crew_bread', $this->live()->key);
    }

    public function test_a_contract_opened_by_hand_after_monday_is_kept_for_the_week(): void
    {
        $this->activePlayers(3);
        $this->travelToParis('2026-12-14 18:30');
        app(ContractEngine::class)->openNow('hull_alloy', 8);

        $this->runAt('2026-12-14 18:31');

        $this->assertSame(['hull_alloy', 40], [$this->live()->key, $this->live()->goal]);
    }

    public function test_closing_a_contract_by_hand_still_pays_those_who_brought_a_crate(): void
    {
        [$player] = $this->activePlayers(1);
        $this->runAt('2026-12-14 18:00');
        $this->bring($player, 1);

        app(ContractEngine::class)->closeNow();
        $this->artisan('contracts:advance')->assertSuccessful();

        $this->assertSame(1, PendingReward::where('user_id', $player->id)->where('source', 'contract')->count());
    }

    public function test_the_scheduler_does_nothing_while_the_feature_is_off(): void
    {
        config(['contracts.enabled' => false]);
        $this->activePlayers(3);

        $this->runAt('2026-12-14 18:00');

        $this->assertSame(0, OrbitalContract::count());
        $this->assertSame(0, DB::table('orbital_contract_weeks')->count());
    }
}
