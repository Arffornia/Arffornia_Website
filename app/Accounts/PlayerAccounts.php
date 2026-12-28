<?php

namespace App\Accounts;

use App\Models\CrashReport;
use App\Models\Progression;
use App\Models\Team;
use App\Models\User;
use App\Services\HomeService;
use App\Services\ProblemReportService;
use App\Services\TeamService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** What a player can ask for about their data: a copy of it, or its deletion. */
class PlayerAccounts
{
    /** Secrets, and what would name someone else. */
    private const NOT_EXPORTED = [
        'sessions' => ['id', 'payload'],
        'personal_access_tokens' => ['token'],
        'money_ledger' => ['actor_id'],
        'path_xp_events' => ['actor_id'],
        'achievement_audit' => ['actor'],
    ];

    public function __construct(
        private readonly PlayerRecords $records,
        private readonly TeamService $teams,
        private readonly ProblemReportService $problemReports,
    ) {}

    /** @throws RuntimeException when nobody, or more than one player, matches */
    public function find(string $nameOrUuid): User
    {
        $uuid = strtolower(str_replace('-', '', $nameOrUuid));
        $found = preg_match('/^[0-9a-f]{32}$/', $uuid) === 1
            ? User::where('uuid', $uuid)->get()
            : User::whereRaw('lower(name) = ?', [mb_strtolower($nameOrUuid)])->orderBy('id')->get();

        // A Minecraft name can change hands, and an account keeps the last one it was seen with.
        return match ($found->count()) {
            0 => throw new RuntimeException("No account for {$nameOrUuid}."),
            1 => $found->firstOrFail(),
            default => throw new RuntimeException("Several accounts are named {$nameOrUuid}, give a UUID: ".$found->implode('uuid', ', ')),
        };
    }

    /** @return array<string, mixed> */
    public function export(User $user): array
    {
        $rows = [];
        foreach ($this->records->owned($user) as $table => $query) {
            $rows[$table] = $this->read($table, $query);
        }
        foreach ($this->records->named($user) as $entry) {
            $rows[$entry['table']] = $this->read($entry['table'], $entry['rows']);
        }

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => $this->decoded((object) array_diff_key($user->getAttributes(), ['remember_token' => null])),
            'team' => $user->team?->only(['id', 'name']),
            'progressions' => Progression::whereKey(array_filter([$user->solo_progression_id, $user->active_progression_id]))->orderBy('id')->get()
                ->map(fn (Progression $progression) => $this->progression($user, $progression))->all(),
            'records' => array_filter($rows),
        ];
    }

    /**
     * What a deletion would do, without writing anything.
     *
     * @return array{deleted: array<string, int>, anonymised: array<string, int>, teams: list<string>, by_hand: list<string>}
     */
    public function preview(User $user): array
    {
        $anonymised = [];
        foreach ([...$this->records->named($user), ...$this->records->asStaff($user)] as $entry) {
            $anonymised[$entry['table'].'.'.implode('+', $entry['clears'])] = $entry['rows']->count();
        }
        $teams = Team::where('founder_id', $user->id)->orWhere('id', $user->team_id)->orderBy('id')->get()
            ->map(function (Team $team) use ($user) {
                $others = $team->members()->whereKeyNot($user->id)->count();

                return "{$team->name}: ".($others > 0 ? "goes on with {$others} other member(s)" : 'closes, nobody else is in it');
            });

        return [
            'deleted' => array_filter(array_map(fn (Builder $rows) => $rows->count(), $this->records->owned($user))),
            'anonymised' => array_filter($anonymised),
            'teams' => array_values($teams->all()),
            'by_hand' => $this->leftByHand($user),
        ];
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $this->teams->leaveForGood($user);
            $user->refresh();

            foreach ($this->records->owned($user) as $rows) {
                $rows->delete();
            }
            foreach ([...$this->records->named($user), ...$this->records->asStaff($user)] as $entry) {
                $entry['rows']->update(array_fill_keys($entry['clears'], null));
            }
            $this->renameTeamsNamedAfter($user);

            $own = array_filter([$user->solo_progression_id, $user->active_progression_id]);
            $user->delete();
            $this->deleteUnusedProgressions($own);
        }, 3);

        $this->problemReports->forgetLimits($user->uuid);
        Cache::forget(HomeService::RANKINGS_CACHE_KEY);
    }

    /** FTB Teams names a team after its founder by default. */
    private function renameTeamsNamedAfter(User $user): void
    {
        $name = '/(?<![A-Za-z0-9_])'.preg_quote($user->name, '/').'(?![A-Za-z0-9_])/i';
        foreach (Team::withTrashed()->get(['id', 'name']) as $team) {
            if (preg_match($name, $team->name) === 1) {
                Team::withTrashed()->whereKey($team->id)->update(['name' => 'Team '.substr($team->id, 0, 8)]);
            }
        }
    }

    /**
     * The player's own progression and the ones it replaced. One that a team or someone else still uses stays.
     *
     * @param  array<int, int>  $own
     */
    private function deleteUnusedProgressions(array $own): void
    {
        $used = fn (string $table, string $column) => DB::table($table)->whereNotNull($column)->select($column);
        $unused = fn () => DB::table('progressions')
            ->whereNotIn('id', $used('teams', 'progression_id'))
            ->whereNotIn('id', $used('users', 'solo_progression_id'))
            ->whereNotIn('id', $used('users', 'active_progression_id'));

        $deletable = $unused()->whereIn('id', $own)->pluck('id')->all();
        $unused()->whereIn('merged_into_id', $deletable)->delete();
        $unused()->whereIn('id', $deletable)->delete();
    }

    /** @return list<string> copies the website cannot reach */
    private function leftByHand(User $user): array
    {
        $left = ['Game server: player data in the world, permissions, log files.'];
        $posted = CrashReport::where('user_id', $user->id)->whereNotNull('notified_at')->orderBy('id')->pluck('id');
        if ($posted->isNotEmpty()) {
            $left[] = 'Discord: the messages of crash report(s) '.$posted->implode(', ').'.';
        }
        $copied = DB::table('problem_reports')->where('player_uuid', $user->uuid)->orderBy('id')->pluck('id');
        if ($copied->isNotEmpty() && (string) config('problem_reports.github.repository') !== '') {
            $left[] = 'GitHub: the issues of problem report(s) '.$copied->implode(', ').'.';
        }

        return $left;
    }

    /** @return array<string, mixed> */
    private function progression(User $user, Progression $progression): array
    {
        return [
            'id' => $progression->id,
            'shared_with_a_team' => $progression->id !== $user->solo_progression_id,
            'stage' => $progression->open_stage ?? $progression->maxStage?->number,
            'milestones' => DB::table('progression_milestones')->where('progression_id', $progression->id)->orderBy('id')
                ->get(['milestone_key', 'completed_at'])->all(),
            'deliveries' => DB::table('progression_deliveries')->where('progression_id', $progression->id)->orderBy('id')
                ->get(['stage_number', 'item', 'count'])->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function read(string $table, Builder $rows): array
    {
        $hidden = array_flip(self::NOT_EXPORTED[$table] ?? []);

        return array_values($rows->get()->map(fn (object $row) => $this->decoded((object) array_diff_key((array) $row, $hidden)))->all());
    }

    /** @return array<string, mixed> with JSON columns as objects instead of quoted text */
    private function decoded(object $row): array
    {
        return array_map(
            fn (mixed $value) => is_string($value) && preg_match('/^[\[{]/', $value) === 1 && json_validate($value) ? json_decode($value, true) : $value,
            (array) $row,
        );
    }
}
