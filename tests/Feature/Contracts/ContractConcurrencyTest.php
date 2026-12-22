<?php

namespace Tests\Feature\Contracts;

use App\Contracts\ContractEngine;
use App\Contracts\DeliveryDesk;
use App\Models\OrbitalContract;
use App\Models\PendingReward;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Real parallel processes on row locks, so Postgres only: skipped on sqlite.
 *
 *   DB_CONNECTION=pgsql DB_HOST=... DB_DATABASE=... vendor/bin/phpunit --filter ContractConcurrencyTest
 */
class ContractConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs Postgres (DB_CONNECTION=pgsql).');
        }
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs the pcntl extension.');
        }
        config(['contracts.enabled' => true]);
        Stage::factory()->create();
        Carbon::setTestNow(Carbon::parse('2026-12-14 18:00', 'Europe/Paris')->utc());
    }

    /** @param callable(int): void $work */
    private function inParallel(int $processes, callable $work): void
    {
        DB::disconnect();
        $children = [];
        for ($i = 0; $i < $processes; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                DB::reconnect();
                try {
                    $work($i);
                } finally {
                    // Leave the child without running PHPUnit shutdown handlers.
                    posix_kill(getmypid(), SIGKILL);
                }
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::reconnect();
    }

    /** @return array{id: string, contract_id: int, player_uuid: string, crates: int, occurred_at: int} */
    private function delivery(User $player, int $crates): array
    {
        return ['id' => (string) Str::uuid(), 'contract_id' => OrbitalContract::sole()->id, 'player_uuid' => $player->uuid, 'crates' => $crates, 'occurred_at' => now()->getTimestampMs()];
    }

    public function test_the_same_delivery_sent_in_parallel_counts_once(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3);
        $delivery = $this->delivery(User::factory()->create(), 3);

        $this->inParallel(6, fn () => app(DeliveryDesk::class)->receive([$delivery]));

        $this->assertSame(3, OrbitalContract::sole()->delivered);
        $this->assertSame(1, DB::table('orbital_contract_deliveries')->count());
    }

    public function test_parallel_deliveries_of_several_players_lose_nothing_and_stop_at_the_goal(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3);
        $deliveries = array_map(fn () => $this->delivery(User::factory()->create(), 5), range(1, 6));

        $this->inParallel(6, fn (int $i) => app(DeliveryDesk::class)->receive([$deliveries[$i]]));

        // 15 for the goal, then one first crate for each of the three players who came last.
        $this->assertSame(18, OrbitalContract::sole()->delivered);
        $this->assertSame(18, (int) DB::table('orbital_contract_players')->sum('crates'));
        $this->assertSame(6, DB::table('orbital_contract_deliveries')->count());
    }

    public function test_parallel_runs_open_one_contract_and_pay_each_player_once(): void
    {
        $players = User::factory()->count(3)->create();
        foreach ($players as $player) {
            DB::table('player_playtime')->insert(['user_id' => $player->id, 'day' => now('UTC')->toDateString(), 'seconds' => 1800]);
        }

        $this->inParallel(6, fn () => app(ContractEngine::class)->advance());
        $this->assertSame(1, OrbitalContract::count());

        app(DeliveryDesk::class)->receive($players->map(fn (User $player) => $this->delivery($player, 1))->values()->all());
        app(ContractEngine::class)->closeNow();
        $this->inParallel(6, fn () => app(ContractEngine::class)->payOutstanding());
        $this->assertSame(3, PendingReward::where('source', 'contract')->count());
        $this->assertSame(3, DB::table('money_ledger')->where('reason', 'reward')->count());
    }
}
