<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $max_stage_id
 * @property int|null $current_milestone_id
 * @property array<array-key, mixed>|null $completed_milestones
 * @property int|null $open_stage
 * @property bool $is_public
 * @property int|null $evaluated_version
 * @property int|null $copied_from_id the progression a team took, which this one is its founder's copy of
 * @property int|null $merged_into_id set on an unused progression: the one that holds what it had
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Progression newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Progression newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Progression query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Progression whereCompletedMilestones($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Progression whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Progression whereCurrentMilestoneId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Progression whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Progression whereMaxStageId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Progression whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class Progression extends Model
{
    use HasFactory;

    protected $fillable = ['max_stage_id', 'current_milestone_id', 'completed_milestones', 'open_stage', 'is_public', 'evaluated_version'];

    // Bookkeeping of team changes, not part of the API shape.
    protected $hidden = ['copied_from_id', 'merged_into_id'];

    protected $casts = ['completed_milestones' => 'array', 'is_public' => 'boolean'];

    /** The game keeps the id a machine was placed for: the id of an unused progression answers for the one that replaced it. */
    public static function inUse(int|string $id): ?self
    {
        $progression = self::find($id);

        return $progression?->merged_into_id === null ? $progression : self::find($progression->merged_into_id);
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        return self::inUse($value);
    }

    /** @return Builder ids for a `whereNotIn`: rankings and statistics leave them out, their content counts where it went */
    public static function unusedIds(): Builder
    {
        return DB::table('progressions')->whereNotNull('merged_into_id')->select('id');
    }

    /** @return BelongsTo<Stage, $this> */
    public function maxStage(): BelongsTo
    {
        return $this->belongsTo(Stage::class, 'max_stage_id');
    }

    /** @return BelongsTo<Milestone, $this> */
    public function currentTargetedMilestone()
    {
        return $this->belongsTo(Milestone::class, 'current_milestone_id');
    }
}
