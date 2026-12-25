<?php

namespace Tests\Feature\Api;

use App\Models\Progression;
use App\Models\User;
use App\Services\TeamService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Team changes answered by several processes at once. Needs a database with row locks (Postgres): skipped on sqlite. */
class TeamSyncConcurrencyTest extends ApiTestCase
{
    private const EVENING = 1_790_000_000;

    private const ROUNDS = 8;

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

    private function sync(User $player, ?string $team, int $second, ?User $owner = null): Closure
    {
        return fn () => app(TeamService::class)->syncPlayerTeam($player->uuid, $team, 'Builders', Carbon::createFromTimestamp(self::EVENING + $second), $owner?->uuid);
    }

    /** @return list<string> */
    private function goalsOf(User $player): array
    {
        return DB::table('progression_milestones')->where('progression_id', $player->refresh()->active_progression_id)->orderBy('milestone_key')->pluck('milestone_key')->all();
    }

    public function test_two_departures_at_once_leave_the_evening_to_the_founder(): void
    {
        for ($round = 0; $round < self::ROUNDS; $round++) {
            [$founder, $friend, $team] = [$this->player(), $this->player(), (string) Str::uuid()];
            $this->sync($founder, $team, 10)();
            $this->sync($friend, $team, 20, $founder)();
            DB::table('progression_milestones')->insert(['progression_id' => $friend->refresh()->active_progression_id, 'milestone_key' => 't2.evening', 'completed_at' => Carbon::createFromTimestamp(self::EVENING + 50), 'completed_by' => $friend->uuid]);

            $answers = $this->inParallel([$this->sync($founder, null, 110), $this->sync($friend, null, 100)]);

            $this->assertSame(['done', 'done'], $answers);
            $this->assertSame([['t2.evening'], []], [$this->goalsOf($founder), $this->goalsOf($friend)]);
            $this->assertDatabaseMissing('teams', ['id' => $team]);
        }
    }

    public function test_two_founders_swapping_teams_at_once_do_not_block_each_other(): void
    {
        for ($round = 0; $round < self::ROUNDS; $round++) {
            [$one, $two] = [$this->player(), $this->player()];
            [$first, $second] = [(string) Str::uuid(), (string) Str::uuid()];
            $this->sync($one, $first, 10)();
            $this->sync($two, $second, 10)();

            $answers = $this->inParallel([
                $this->sync($one, $second, 100, $two), $this->sync($two, $first, 100, $one),
                $this->sync($one, null, 110), $this->sync($two, null, 110),
            ]);

            $this->assertSame(['done', 'done', 'done', 'done'], $answers);
            $this->assertSame([null, null], [$one->refresh()->team_id, $two->refresh()->team_id]);
            $this->assertNull(Progression::findOrFail($one->active_progression_id)->merged_into_id);
        }
    }

    public function test_two_first_members_at_once_make_one_team(): void
    {
        for ($round = 0; $round < self::ROUNDS; $round++) {
            [$founder, $friend, $team] = [$this->player(), $this->player(), (string) Str::uuid()];
            $progressionId = $founder->solo_progression_id;

            $answers = $this->inParallel([$this->sync($founder, $team, 10, $founder), $this->sync($friend, $team, 11, $founder)]);

            $this->assertSame(['done', 'done'], $answers);
            $this->assertSame([$progressionId, $progressionId], [$founder->refresh()->active_progression_id, $friend->refresh()->active_progression_id]);
        }
    }

    /**
     * @param  list<Closure(): bool>  $calls  one process each
     * @return list<string> `done`, or the error of each
     */
    private function inParallel(array $calls): array
    {
        DB::disconnect();
        $startAt = microtime(true) + 0.3;
        $children = [];
        foreach ($calls as $call) {
            $answer = tempnam(sys_get_temp_dir(), 'team');
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    DB::reconnect();
                    usleep((int) max(0, ($startAt - microtime(true)) * 1_000_000));
                    file_put_contents($answer, $call() ? 'done' : 'refused');
                    DB::disconnect();
                } catch (\Throwable $e) {
                    file_put_contents($answer, $e->getMessage());
                } finally {
                    // Leave the child without running PHPUnit shutdown handlers.
                    posix_kill(getmypid(), SIGKILL);
                }
            }
            $children[$pid] = $answer;
        }
        $answers = [];
        foreach ($children as $pid => $answer) {
            pcntl_waitpid($pid, $status);
            $answers[] = file_get_contents($answer);
            unlink($answer);
        }
        DB::reconnect();

        return $answers;
    }
}
