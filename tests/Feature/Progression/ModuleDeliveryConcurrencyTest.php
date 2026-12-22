<?php

namespace Tests\Feature\Progression;

use App\Models\Progression;
use App\Progression\ProgressionStateService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * Sends module deliveries from parallel processes, as a retry that overtakes the call it repeats does.
 * Needs a database with row locks (Postgres): skipped on sqlite.
 */
class ModuleDeliveryConcurrencyTest extends ProgressionTestCase
{
    private const CORE = 'arffornia:seed_core';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs Postgres (DB_CONNECTION=pgsql).');
        }
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs the pcntl extension.');
        }
    }

    /** The other processes only see committed rows, so this test runs without the usual transaction. */
    public function beginDatabaseTransaction(): void {}

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_a_delivery_sent_twice_at_once_counts_once_beside_another_one_and_opens_one_stage(): void
    {
        $this->stage->update(['threshold' => 0.6, 'module' => [['item' => self::CORE, 'count' => 8]]]);
        $this->milestone(['name' => 'a']);
        $this->milestone(['name' => 'b', 'stage_id' => $this->stage(2)->id]);
        $this->publish()->assertCreated();
        $progressionId = $this->player()->active_progression_id;
        $delivery = fn (string $id, int $count) => ['id' => $id, 'type' => 'module_delivered', 'stage' => 1, 'item' => self::CORE, 'count' => $count];

        $this->inParallel([
            $delivery('dlv-00000001', 5), $delivery('dlv-00000001', 5), $delivery('dlv-00000001', 5), $delivery('dlv-00000002', 3),
        ], $progressionId);
        $this->sendEvents($progressionId, [$this->completed('evt-00000001', 'arffornia/a')])->assertJsonPath('state.open_stage', 2);

        $this->assertSame(8, (int) DB::table('progression_deliveries')->where('progression_id', $progressionId)->value('count'));
        $this->assertSame(1, DB::table('progression_events')->where('type', 'stage_opened')->count());
    }

    /** @param list<array<string, mixed>> $events one process each */
    private function inParallel(array $events, int $progressionId): void
    {
        DB::disconnect();
        $children = [];
        foreach ($events as $event) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                DB::reconnect();
                $states = app(ProgressionStateService::class);
                $states->apply(Progression::find($progressionId), [$event], $states->snapshot());
                DB::disconnect();
                // Leave the child without running PHPUnit shutdown handlers.
                posix_kill(getmypid(), SIGKILL);
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::reconnect();
    }
}
