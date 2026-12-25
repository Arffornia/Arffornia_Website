<?php

namespace Tests\Feature\Progression;

use App\Models\Progression;
use App\Models\Team;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Random\Randomizer;

/**
 * One founder, their friends and up to five teams. Next to the site it keeps its own account of the evening: who is
 * where, when the founder was last in each team, and where and when each goal was done.
 */
class RandomEvening
{
    private const ALONE = 'alone';

    /** @var array<string, array{where: string, by: string, at: int}> */
    private array $goals = [];

    /** @var array<string, array{founderLeft: int|null, othersLeft: int|null, friendWorked: int, lastPresence: int}> */
    private array $teams = [];

    /** @var array<int, string|null> the team of each player for the site, the founder at 0 */
    private array $places;

    /** @var array<int, int> friends whose departure was observed but not sent yet, with its time */
    private array $late = [];

    /** @var array<int, true> */
    private array $placedFor = [];

    /** @var list<string> */
    private array $story = [];

    private int $rows = 0;

    /** @param list<User> $friends */
    public function __construct(
        private readonly Randomizer $random,
        private readonly string $label,
        private readonly User $founder,
        private readonly array $friends,
        private readonly Closure $move,
        private readonly Closure $work,
        private readonly Closure $now,
        private readonly Closure $tick,
    ) {
        $this->places = array_fill(0, count($friends) + 1, null);
    }

    public function play(int $steps): void
    {
        if ($this->chance(75)) {
            $this->foundOneTeamPerFriend();
        }
        for ($step = 0; $step < $steps; $step++) {
            if ($this->late !== [] && $this->chance(30)) {
                $this->sendLateDeparture();
            } elseif ($this->chance(50)) {
                $this->founderPlays();
            } else {
                $this->friendPlays($this->random->getInt(1, count($this->friends)));
            }
            $this->check();
        }
        while ($this->late !== []) {
            $this->sendLateDeparture();
            $this->check();
        }
        foreach ($this->random->shuffleArray(array_keys(array_filter($this->places))) as $who) {
            $this->move($who, null);
            $this->check();
        }
    }

    /** The founder leaves a friend behind in each of three or four teams: random moves alone rarely get there. */
    private function foundOneTeamPerFriend(): void
    {
        foreach (range(1, $this->random->getInt(3, 4)) as $who) {
            $team = (string) Str::uuid();
            $this->move(0, $team);
            $this->move($who, $team);
            $this->work($this->random->getInt(0, 1) * $who);
            $this->move(0, null);
            $this->check();
        }
    }

    private function founderPlays(): void
    {
        $others = array_values(array_diff(array_keys($this->teams), [$this->places[0]]));
        $dice = $this->random->getInt(1, 100);
        if ($dice <= 45 && $others !== []) {
            $this->move(0, $this->pick($others));
        } elseif ($dice <= 60 && count($this->teams) < 5) {
            $this->move(0, (string) Str::uuid());
            Assert::assertSame([], array_diff($this->doneIn(self::ALONE), $this->goalsOn($this->founder->active_progression_id)), $this->story('A new team starts with what its founder had'));
        } elseif ($dice <= 80 && $this->places[0] !== null) {
            $this->move(0, null);
        } else {
            $this->work(0);
        }
    }

    private function friendPlays(int $who): void
    {
        if (isset($this->late[$who])) {
            return;
        }
        $others = array_values(array_diff(array_keys($this->teams), [$this->places[$who]]));
        $dice = $this->random->getInt(1, 100);
        if ($this->places[$who] !== null && $dice <= 30) {
            $this->move($who, null);
        } elseif ($this->places[$who] !== null && $dice <= 45) {
            $this->story[] = "friend {$who} leaves, not sent yet";
            // The next work and calls come later than this departure.
            $this->late[$who] = ($this->tick)();
        } elseif ($others !== [] && $dice <= 80) {
            $this->move($who, $this->pick($others));
        } else {
            $this->work($who);
        }
    }

    private function sendLateDeparture(): void
    {
        $who = array_key_first($this->late);
        $at = $this->late[$who];
        unset($this->late[$who]);
        $this->move($who, null, $at);
    }

    private function move(int $who, ?string $team, ?int $observedAt = null): void
    {
        $this->story[] = ($who === 0 ? 'founder' : "friend {$who}").' goes '.($team === null ? 'alone' : 'to '.substr($team, 0, 4)).($observedAt === null ? '' : ', sent late');
        ($this->move)($this->player($who), $team, $who === 0 ? null : $this->founder, $observedAt);

        $left = $this->places[$who];
        $this->places[$who] = null;
        if ($left !== null) {
            $time = $observedAt ?? ($this->now)();
            if ($who === 0) {
                $this->teams[$left]['founderLeft'] = $time;
            } else {
                $this->teams[$left]['othersLeft'] = max($time, $this->teams[$left]['othersLeft'] ?? 0);
            }
            if (! in_array($left, $this->places, true)) {
                $this->close($left);
            }
        }
        if ($team !== null) {
            $this->places[$who] = $team;
            $this->teams[$team] ??= ['founderLeft' => null, 'othersLeft' => null, 'friendWorked' => 0, 'lastPresence' => 0];
            if ($who === 0) {
                $this->teams[$team]['founderLeft'] = null;
            }
        }
        if ($this->places[0] !== null) {
            $this->teams[$this->places[0]]['lastPresence'] = PHP_INT_MAX;
        }
        foreach ($this->teams as $id => $known) {
            if ($id !== $this->places[0] && $known['lastPresence'] === PHP_INT_MAX) {
                $this->teams[$id]['lastPresence'] = ($this->now)();
            }
        }
        $this->placedFor[$this->founder->refresh()->active_progression_id] = true;
    }

    /** The founder takes the team back unless a friend worked in it after they left, and stayed longer. */
    private function close(string $team): void
    {
        $known = $this->teams[$team];
        if ($known['othersLeft'] !== null && $known['othersLeft'] > $known['founderLeft'] && $known['friendWorked'] > $known['founderLeft']) {
            return;
        }
        unset($this->teams[$team]);
        foreach ($this->goals as $goal => $done) {
            if ($done['where'] === $team) {
                $this->goals[$goal]['where'] = self::ALONE;
            }
        }
    }

    private function work(int $who): void
    {
        $goal = sprintf('goal%02d', count($this->goals));
        $where = $this->places[$who] ?? ($who === 0 ? self::ALONE : "friend {$who}");
        $this->story[] = ($who === 0 ? 'founder' : "friend {$who}")." does {$goal}";
        ($this->work)($this->player($who), $goal);
        $this->goals[$goal] = ['where' => $where, 'by' => $this->player($who)->uuid, 'at' => ($this->now)()];
        if ($who !== 0 && isset($this->teams[$where])) {
            $this->teams[$where]['friendWorked'] = ($this->now)();
        }
    }

    private function check(): void
    {
        $solo = $this->founder->refresh()->solo_progression_id;
        $found = $this->goalsOn($solo);
        Assert::assertSame([], array_diff($this->doneIn(self::ALONE), $found), $this->story('The founder lost goals'));
        foreach ($found as $goal) {
            $where = $this->goals[$goal]['where'];
            Assert::assertTrue($where === self::ALONE || $this->goals[$goal]['at'] <= ($this->teams[$where]['lastPresence'] ?? 0), $this->story("The founder has {$goal}, done after they left"));
        }

        $inUse = [$solo, $this->founder->active_progression_id];
        foreach (Team::withTrashed()->pluck('progression_id', 'id') as $team => $progressionId) {
            $inUse[] = $progressionId;
            $found = $this->goalsOn($progressionId);
            Assert::assertSame([], array_diff($this->doneIn($team), $found), $this->story('A team lost goals'));
            foreach ($found as $goal) {
                Assert::assertTrue($this->goals[$goal]['where'] === $team || $this->goals[$goal]['at'] <= $this->teams[$team]['lastPresence'], $this->story("Team {$team} has {$goal}, done elsewhere after its founder left"));
            }
        }
        foreach ($this->friends as $index => $friend) {
            $inUse[] = $friend->refresh()->active_progression_id;
            Assert::assertSame($this->doneIn('friend '.($index + 1)), $this->goalsOn($friend->solo_progression_id), $this->story('A friend alone has their own goals only'));
        }

        $this->checkRows(array_unique($inUse));
    }

    /** @param  array<int>  $inUse */
    private function checkRows(array $inUse): void
    {
        $merged = Progression::pluck('merged_into_id', 'id');
        Assert::assertGreaterThanOrEqual($this->rows, $merged->count(), $this->story('A progression was deleted'));
        $this->rows = $merged->count();
        foreach ($inUse as $id) {
            Assert::assertNull($merged[$id], $this->story("Progression {$id} is used but was replaced"));
        }
        foreach (array_keys($this->placedFor) as $id) {
            Assert::assertNull($merged[$merged[$id] ?? $id], $this->story("The machines of {$id} lead to a replaced progression"));
        }

        $live = $merged->filter(fn (?int $into) => $into === null)->keys();
        $names = array_map(fn (array $done) => [$done['by']], $this->goals);
        $named = DB::table('progression_milestones')->whereIn('progression_id', $live)->whereNotNull('completed_by')->orderBy('milestone_key')->get();
        Assert::assertSame($names, $named->groupBy('milestone_key')->map(fn ($rows) => $rows->pluck('completed_by')->all())->all(), $this->story('Each goal counts once, for who did it'));
        $delivered = DB::table('progression_events')->whereIn('progression_id', $live)->where('type', 'module_delivered')->orderBy('event_id')->get();
        Assert::assertSame(array_values($names), $delivered->groupBy('event_id')->map(fn ($rows) => $rows->pluck('actor')->all())->values()->all(), $this->story('Each delivery counts once, for who made it'));

        $counts = DB::table('progression_deliveries')->whereIn('progression_id', $live)->pluck('count', 'progression_id')->map(fn ($count) => (int) $count);
        $goals = DB::table('progression_milestones')->whereIn('progression_id', $live)->selectRaw('progression_id, count(*) * 3 as items')->groupBy('progression_id')->pluck('items', 'progression_id')->map(fn ($items) => (int) $items);
        Assert::assertEquals($goals->all(), $counts->all(), $this->story('Three items for each goal'));
    }

    /** @return list<string> */
    private function goalsOn(int $progressionId): array
    {
        return DB::table('progression_milestones')->where('progression_id', $progressionId)->orderBy('milestone_key')->pluck('milestone_key')->all();
    }

    /** @return list<string> */
    private function doneIn(string $where): array
    {
        return array_keys(array_filter($this->goals, fn (array $done) => $done['where'] === $where));
    }

    private function player(int $who): User
    {
        return $who === 0 ? $this->founder : $this->friends[$who - 1];
    }

    private function chance(int $percent): bool
    {
        return $this->random->getInt(1, 100) <= $percent;
    }

    /** @param  list<string>  $items */
    private function pick(array $items): string
    {
        return $items[$this->random->getInt(0, count($items) - 1)];
    }

    private function story(string $rule): string
    {
        return "{$rule} ({$this->label}):\n".implode("\n", $this->story);
    }
}
