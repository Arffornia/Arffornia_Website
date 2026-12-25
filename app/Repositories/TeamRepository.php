<?php

namespace App\Repositories;

use App\Models\Progression;
use App\Models\Stage;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class TeamRepository
{
    /**
     * Finds a team by the UUID of its FTB team, or creates it from its founder's progression.
     */
    public function findOrCreateTeam(string $teamUuid, string $teamName, User $founder): Team
    {
        // Use restore() to undo a soft delete if the team is being recreated.
        $team = Team::withTrashed()->where('id', $teamUuid)->first();

        if ($team) {
            if ($team->trashed()) {
                $team->restore();
            }

            return $team;
        }

        return DB::transaction(fn () => Team::create([
            'id' => $teamUuid,
            'name' => $teamName,
            'founder_id' => $founder->id,
            'progression_id' => $this->takeOverSoloProgression($founder)->id,
        ]));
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

        $founder->solo_progression_id = $this->copyOf($progression)->id;
        $founder->save();
        $founder->unsetRelation('soloProgression');

        return $progression;
    }

    /** Nobody is named on the copied goals and the events stay behind, so rankings count each thing once. */
    private function copyOf(Progression $progression): Progression
    {
        $copy = $progression->replicate();
        $copy->save();

        DB::table('progression_milestones')->insertUsing(
            ['progression_id', 'milestone_key', 'completed_at'],
            DB::table('progression_milestones')->where('progression_id', $progression->id)
                ->selectRaw('?, milestone_key, completed_at', [$copy->id]),
        );
        DB::table('progression_deliveries')->insertUsing(
            ['progression_id', 'stage_number', 'item', 'count'],
            DB::table('progression_deliveries')->where('progression_id', $progression->id)
                ->selectRaw('?, stage_number, item, count', [$copy->id]),
        );

        return $copy;
    }

    /**
     * Undoes the take-over. The team row goes for good: soft-deleted, it would mark the progression as retired.
     */
    public function giveBackToFounder(Team $team, User $founder): void
    {
        $copyId = $founder->solo_progression_id;
        $founder->solo_progression_id = $team->progression_id;
        $founder->active_progression_id = $team->progression_id;
        $founder->save();
        $founder->unsetRelation('soloProgression');
        $team->forceDelete();
        Progression::whereKey($copyId)->delete();
    }

    /**
     * Finds a team by its UUID.
     */
    public function findByUuid(string $teamUuid): ?Team
    {
        return Team::find($teamUuid);
    }

    /**
     * Performs a soft delete on a team.
     */
    public function softDelete(string $teamUuid): bool
    {
        $team = $this->findByUuid($teamUuid);
        if ($team) {
            return $team->delete();
        }

        return false;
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
