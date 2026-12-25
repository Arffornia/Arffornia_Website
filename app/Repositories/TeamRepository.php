<?php

namespace App\Repositories;

use App\Models\Progression;
use App\Models\Stage;
use App\Models\Team;
use App\Models\User;
use App\Progression\ProgressionStateService;
use App\Progression\ProgressionUnion;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class TeamRepository
{
    private const TEAM_CHANGES_LOCK = 1_735_084_800;

    public function __construct(private readonly ProgressionUnion $union) {}

    /**
     * One team change at a time, until the end of the transaction. A lock on the team row would not do: the row does
     * not exist yet when a team is created, and one change can touch two teams, their founders and their members.
     * Rows are then locked users first, in id order, and progressions after them, as everywhere else.
     */
    public function lockTeamChanges(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [self::TEAM_CHANGES_LOCK]);
        }
    }

    /**
     * Locks every player a change of these teams can move: their members, their founders, and the members of the
     * teams those founders created since.
     *
     * @param  list<int>  $userIds
     * @param  list<string>  $teamIds
     */
    public function lockPlayersAround(array $userIds, array $teamIds): void
    {
        $founderIds = Team::withTrashed()->whereKey($teamIds)->whereNotNull('founder_id')->pluck('founder_id')->all();
        $playerIds = array_values(array_unique([...$userIds, ...$founderIds]));
        $teams = Team::withTrashed()->whereIn('founder_id', $playerIds)->select('id');

        User::where(fn ($query) => $query->whereKey($playerIds)->orWhereIn('team_id', $teamIds)->orWhereIn('team_id', $teams))
            ->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /** A soft-deleted team is live again as soon as someone is seen in it. */
    public function reopen(string $teamUuid): ?Team
    {
        $team = Team::withTrashed()->find($teamUuid);
        if ($team?->trashed()) {
            $team->restore();
        }

        return $team;
    }

    public function create(string $teamUuid, string $teamName, User $founder): Team
    {
        return Team::create([
            'id' => $teamUuid,
            'name' => $teamName,
            'founder_id' => $founder->id,
            'progression_id' => $this->takeOverSoloProgression($founder)->id,
        ]);
    }

    /**
     * The team gets the founder's own progression, not a copy: the game ties every machine they placed to its id.
     * The founder keeps a copy to go back to.
     */
    private function takeOverSoloProgression(User $founder): Progression
    {
        $progression = $founder->soloProgression;
        if ($progression === null) {
            return Progression::create([
                'max_stage_id' => Stage::where('number', 1)->firstOrFail()->id,
                'completed_milestones' => [],
            ]);
        }

        $founder->solo_progression_id = $this->union->copyOf($progression)->id;
        $founder->save();
        $founder->unsetRelation('soloProgression');

        return $progression;
    }

    /**
     * Undoes the take-over: the team's progression takes the place of the one its founder had when they left, wherever
     * that one is now, also in a team they created since. The team row goes for good: soft-deleted, it would mark
     * the progression as retired.
     */
    public function giveBackToFounder(Team $team): void
    {
        $progression = $team->progression;
        $founderId = $team->founder_id;
        $ownId = $team->founder_progression_id ?? $team->founder?->solo_progression_id;
        $team->forceDelete();

        $own = $ownId === null ? null : Progression::inUse($ownId);
        if ($own !== null && $own->id !== $progression->id) {
            $this->union->carryIntoCopiesOf($own, $progression);
            $this->union->absorb($progression, $own);
            Team::withTrashed()->where('progression_id', $own->id)->update(['progression_id' => $progression->id]);
            User::where('solo_progression_id', $own->id)->update(['solo_progression_id' => $progression->id]);
            User::where('active_progression_id', $own->id)->update(['active_progression_id' => $progression->id]);
        }
        User::whereKey($founderId)->whereNull('solo_progression_id')->update(['solo_progression_id' => $progression->id]);
        User::whereKey($founderId)->whereNull('team_id')->update(['active_progression_id' => DB::raw('solo_progression_id')]);
    }

    /** Whether someone other than the founder advanced the team's progression after `$since`. */
    public function othersAdvancedAfter(Team $team, User $founder, CarbonInterface $since): bool
    {
        $byAnother = fn (string $column) => fn (Builder $query) => $query->whereNull($column)->orWhere($column, '!=', $founder->uuid);

        return DB::table('progression_milestones')->where('progression_id', $team->progression_id)
            ->where('completed_at', '>', $since)->where($byAnother('completed_by'))->exists()
            || DB::table('progression_events')->where('progression_id', $team->progression_id)
                ->where('type', ProgressionStateService::EVENT_MODULE)
                ->where('occurred_at', '>', $since)->where($byAnother('actor'))->exists();
    }

    /**
     * Finds a team by its UUID.
     */
    public function findByUuid(string $teamUuid): ?Team
    {
        return Team::find($teamUuid);
    }

    /**
     * A team progression is retired once its team is soft-deleted. Solo progressions never are.
     */
    public function isProgressionRetired(int $progressionId): bool
    {
        return Team::onlyTrashed()->where('progression_id', $progressionId)->exists()
            && ! Team::where('progression_id', $progressionId)->exists();
    }
}
