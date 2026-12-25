<?php

namespace Tests\Feature\Progression;

use App\Models\User;
use App\Progression\SnapshotStore;
use App\Repositories\HomeRepository;
use App\Services\TeamService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * A founder who goes back to their earlier teams. Each goal comes with a delivery of three items, and a team change
 * is refused above a fixed number of queries, so an endless one fails instead of hanging.
 */
class FounderOfSeveralTeamsTest extends ProgressionTestCase
{
    private const CORE = 'arffornia:seed_core';

    private const EVENING = 1_790_000_000;

    private const MAX_QUERIES = 150;

    private int $second = 0;

    private int $queries = 0;

    private bool $isMoving = false;

    protected function setUp(): void
    {
        parent::setUp();
        DB::listen(function () {
            if ($this->isMoving && ++$this->queries > self::MAX_QUERIES) {
                throw new RuntimeException('One team change made more than '.self::MAX_QUERIES.' queries.');
            }
        });
    }

    private function move(User $player, ?string $team, ?User $owner = null, ?int $observedAt = null): void
    {
        [$this->queries, $this->isMoving] = [0, true];
        app(TeamService::class)->syncPlayerTeam($player->uuid, $team, 'Builders', Carbon::createFromTimestamp(self::EVENING + ($observedAt ?? ++$this->second)), $owner?->uuid);
        $this->isMoving = false;
        $player->refresh();
    }

    private function work(User $player, string $goal): void
    {
        $progressionId = $player->refresh()->active_progression_id;
        $at = Carbon::createFromTimestamp(self::EVENING + ++$this->second);
        DB::table('progression_milestones')->insert(['progression_id' => $progressionId, 'milestone_key' => $goal, 'completed_at' => $at, 'completed_by' => $player->uuid]);
        DB::table('progression_events')->insert([
            'progression_id' => $progressionId, 'type' => 'module_delivered', 'event_id' => "dlv-{$goal}", 'stage_number' => 1,
            'payload' => json_encode(['item' => self::CORE, 'count' => 3]), 'actor' => $player->uuid, 'occurred_at' => $at,
        ]);
        DB::table('progression_deliveries')->upsert(
            [['progression_id' => $progressionId, 'stage_number' => 1, 'item' => self::CORE, 'count' => 3]],
            ['progression_id', 'stage_number', 'item'],
            ['count' => DB::raw('progression_deliveries.count + 3')],
        );
    }

    /** @return array{list<string>, int} the goals of a progression, and how many items it was given */
    private function contentOf(int $progressionId): array
    {
        return [
            DB::table('progression_milestones')->where('progression_id', $progressionId)->orderBy('milestone_key')->pluck('milestone_key')->all(),
            (int) DB::table('progression_deliveries')->where('progression_id', $progressionId)->sum('count'),
        ];
    }

    private function foundWith(User $founder, User $friend): string
    {
        $team = (string) Str::uuid();
        $this->move($founder, $team);
        $this->move($friend, $team, $founder);

        return $team;
    }

    public function test_leaving_the_last_of_several_teams_ends(): void
    {
        $founder = $this->player();
        [$friends, $teams] = [[], []];
        foreach (range(0, 3) as $n) {
            $friends[$n] = $this->player();
            $teams[$n] = $this->foundWith($founder, $friends[$n]);
            $this->work($founder, "goal{$n}");
            $this->move($founder, null);
        }
        $this->move($founder, $teams[1]);
        $this->move($friends[1], null);
        $this->move($founder, null);
        $this->move($friends[3], null);

        $this->move($friends[0], null);

        $this->assertSame([['goal0', 'goal1', 'goal3'], 9], $this->contentOf($founder->refresh()->active_progression_id));
    }

    public function test_a_friend_never_receives_the_work_of_a_team_founded_after_theirs(): void
    {
        [$founder, $first, $second, $third] = [$this->player(), $this->player(), $this->player(), $this->player()];
        $firstTeam = $this->foundWith($founder, $first);
        $this->move($founder, null);
        $this->foundWith($founder, $second);
        $this->move($founder, null);
        $this->foundWith($founder, $third);
        $this->work($third, 'third_team');
        $this->move($founder, null);
        $this->move($founder, $firstTeam);
        $this->move($first, null);
        $this->move($founder, null);

        $this->move($third, null);

        $this->assertSame([[], 0], $this->contentOf($second->refresh()->active_progression_id));
        $this->assertSame([['third_team'], 3], $this->contentOf($founder->refresh()->active_progression_id));
    }

    public function test_the_founder_stays_named_on_everything_they_did(): void
    {
        $this->milestone(['name' => 'a']);
        $this->milestone(['name' => 'b']);
        $this->milestone(['name' => 'c']);
        $this->publish()->assertCreated();
        [$founder, $first, $second] = [$this->player(), $this->player(), $this->player()];
        $this->work($founder, 'arffornia/a');
        $firstTeam = $this->foundWith($founder, $first);
        $this->work($founder, 'arffornia/b');
        $this->move($founder, null);
        $this->foundWith($founder, $second);
        $this->work($founder, 'arffornia/c');
        $this->move($founder, null);
        $this->move($founder, $firstTeam);
        $this->move($first, null);
        $this->move($founder, null);

        $this->move($second, null);

        $this->assertSame([['arffornia/a', 'arffornia/b', 'arffornia/c'], 9], $this->contentOf($founder->refresh()->active_progression_id));
        $home = app(HomeRepository::class);
        $snapshot = app(SnapshotStore::class)->current();
        $this->assertSame([3, 9], [$home->topByMilestones(3, $snapshot)->first()['value'], $home->topByDeliveries(3)->first()['value']]);
    }

    public function test_the_machines_of_an_emptied_team_do_not_follow_a_closed_one(): void
    {
        [$founder, $first, $second] = [$this->player(), $this->player(), $this->player()];
        $this->foundWith($founder, $first);
        $placedFor = $founder->active_progression_id;
        $this->move($founder, null);
        $this->foundWith($founder, $second);
        $this->move($founder, null);
        $this->work($second, 'later');
        $this->move($second, null);

        $this->move($first, null);

        $this->assertSame($placedFor, $founder->refresh()->active_progression_id);
        $this->getJson("/api/progression/{$placedFor}")->assertOk()->assertJsonPath('retired', false);
    }

    /** @return iterable<string, array{int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, 8) as $group) {
            yield "seeds of group {$group}" => [$group];
        }
    }

    /**
     * Random evenings where the founder goes back to earlier teams more often than anything else, and some departures
     * arrive late. The rules are checked after every call, against what the test itself knows of who did what, where
     * and when.
     */
    #[DataProvider('seeds')]
    public function test_random_evenings_of_a_founder_of_several_teams(int $group): void
    {
        foreach (range(1, 25) as $n) {
            DB::beginTransaction();
            (new RandomEvening(
                new Randomizer(new Mt19937($group * 1000 + $n)),
                'seed '.($group * 1000 + $n),
                $this->player(),
                [$this->player(), $this->player(), $this->player(), $this->player()],
                $this->move(...),
                $this->work(...),
                fn () => $this->second,
                fn () => ++$this->second,
            ))->play(40);
            DB::rollBack();
        }
    }
}
