<?php

namespace App\Services;

use App\Models\Milestone;
use App\Models\MilestoneClosure;
use App\Models\Progression;
use App\Models\Stage;
use App\Models\Team;
use App\Models\User;
use App\Paths\PathProgress;
use App\Progression\ProgressionStateService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service class for handling business logic related to player and team progression.
 */
class ProgressionService
{
    public function __construct(private readonly ProgressionStateService $states, private readonly PathProgress $paths) {}

    /**
     * Removes a milestone from a user's active progression.
     * Note: This action will NOT demote the player's stage, even if the completion
     * ratio drops below the threshold, as per the design requirements.
     *
     * @param  User  $user  The user to modify.
     * @param  int  $milestoneId  The ID of the milestone to remove.
     * @return bool True on success.
     */
    public function removeMilestone(User $user, int $milestoneId): bool
    {
        $progression = $user->activeProgression;
        if (! $progression) {
            Log::error("ProgressionService: Could not find active progression for user {$user->uuid}");

            return false;
        }

        return DB::transaction(function () use ($progression, $milestoneId) {
            $progression = Progression::whereKey($progression->id)->lockForUpdate()->firstOrFail();
            $completed = $progression->completed_milestones ?? [];

            if (in_array($milestoneId, $completed)) {
                $progression->completed_milestones = array_values(array_diff($completed, [$milestoneId]));
                $progression->save();
            }
            $this->states->removeLegacyCompletion($progression, $milestoneId);

            return true;
        });
    }

    public const RESET_ALL = 'all';

    public const RESET_PATHS = 'paths';

    /**
     * Puts the user back to a new player's. `all`: the active progression (no milestone, delivery or event, no
     * target, the first stage; a team progression is reset for the whole team) and the paths. `paths`: only the
     * player's paths, path XP, quests and level grants. Arffs, cosmetics, purchases and achievements stay.
     *
     * @param  self::RESET_*  $scope
     * @return array{reset: bool, progression_id: int|null} reset false when `all` finds no active progression
     */
    public function resetProgression(User $user, string $actor, string $scope = self::RESET_ALL): array
    {
        $progression = $scope === self::RESET_ALL ? $user->activeProgression : null;
        if ($scope === self::RESET_ALL && ! $progression) {
            return ['reset' => false, 'progression_id' => null];
        }
        $firstStageId = $progression ? (Stage::where('number', 1)->value('id') ?? throw new \RuntimeException('No stage 1: cannot reset a progression.')) : null;

        DB::transaction(function () use ($user, $progression, $firstStageId) {
            if ($progression) {
                foreach (Progression::whereKey($this->withFounderCopy($progression))->orderBy('id')->lockForUpdate()->get() as $locked) {
                    DB::table('progression_milestones')->where('progression_id', $locked->id)->delete();
                    DB::table('progression_deliveries')->where('progression_id', $locked->id)->delete();
                    DB::table('progression_events')->where('progression_id', $locked->id)->delete();
                    $locked->forceFill([
                        'completed_milestones' => [],
                        'current_milestone_id' => null,
                        'open_stage' => null,
                        'evaluated_version' => null,
                        'max_stage_id' => $firstStageId,
                    ])->save();
                }
            }
            $this->paths->reset($user);
        });
        if ($progression) {
            Cache::forget(HomeService::RANKINGS_CACHE_KEY);
        }
        Log::info('Player reset to a new player\'s.', ['scope' => $scope, 'progression_id' => $progression?->id, 'user_uuid' => $user->uuid, 'by' => $actor]);

        return ['reset' => true, 'progression_id' => $progression?->id];
    }

    /**
     * The copy a founder keeps while in their team joins the team's progression again when they leave last: left as
     * it is, it would bring back what the reset removed.
     *
     * @return list<int>
     */
    private function withFounderCopy(Progression $progression): array
    {
        $founderId = Team::where('progression_id', $progression->id)->value('founder_id');
        $copyId = User::whereKey($founderId)->where('active_progression_id', $progression->id)->value('solo_progression_id');

        return array_values(array_filter([$progression->id, $copyId]));
    }

    /**
     * Targets a milestone by key (spec 017 rule 3): it must be in the published snapshot, not done yet,
     * its stage open and every prerequisite done. Same rule as the Space Elevator delivery, so a
     * target can always be delivered.
     *
     * @return 'ok'|'no_progression'|'no_model'|'unknown_milestone'|'milestone_unavailable'
     */
    public function setTargetMilestoneByKey(User $user, string $key): string
    {
        $progression = $user->activeProgression;
        if (! $progression) {
            return 'no_progression';
        }
        $snapshot = $this->states->snapshot();
        if ($snapshot === null) {
            return 'no_model';
        }
        $milestoneId = isset($snapshot->milestones[$key]) ? Milestone::where('key', $key)->value('id') : null;
        if ($milestoneId === null) {
            return 'unknown_milestone';
        }
        if (! $this->states->isTargetable($progression, $snapshot, $key)) {
            return 'milestone_unavailable';
        }

        $progression->current_milestone_id = $milestoneId;
        $progression->save();

        return 'ok';
    }

    /**
     * Sets the currently targeted milestone for a user's active progression after validation.
     *
     * @param  User  $user  The user to update.
     * @param  int|null  $milestoneId  The ID of the new target milestone, or null to clear it.
     * @return bool True on success.
     */
    public function setTargetMilestone(User $user, ?int $milestoneId): bool
    {
        $progression = $user->activeProgression;
        if (! $progression) {
            Log::warning("ProgressionService: Could not find active progression for user {$user->uuid} to set target.");

            return false;
        }

        if ($milestoneId === null) {
            $progression->current_milestone_id = null;

            return $progression->save();
        }

        $targetMilestone = Milestone::with('stage')->find($milestoneId);
        if (! $targetMilestone) {
            Log::debug("setTargetMilestone: Target milestone with ID {$milestoneId} not found.");

            return false;
        }

        $maxStage = $progression->maxStage;
        if (! $maxStage) {
            Log::error("ProgressionService: Progression {$progression->id} has an invalid max_stage_id.");

            return false;
        }

        $completedMilestones = $progression->completed_milestones ?? [];

        // The player cannot target a milestone from a stage higher than their maximum unlocked stage.
        if ($targetMilestone->stage->number > $maxStage->number) {
            Log::info("Player {$user->uuid} tried to target milestone {$milestoneId} from stage {$targetMilestone->stage->number}, but max stage is {$maxStage->number}.");

            return false;
        }

        // We collect all milestones that have a direct link to our target.
        $predecessorIds = MilestoneClosure::where('descendant_id', $milestoneId)->pluck('milestone_id')->all();

        if (! empty($predecessorIds)) {
            $intersection = array_intersect($predecessorIds, $completedMilestones);

            if (empty($intersection)) {
                Log::info("Player {$user->uuid} tried to target milestone {$milestoneId} without completing any prerequisite.");

                return false;
            }
        }

        $progression->current_milestone_id = $milestoneId;

        return $progression->save();
    }
}
