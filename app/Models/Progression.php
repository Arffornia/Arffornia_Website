<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $max_stage_id
 * @property int|null $current_milestone_id
 * @property array<array-key, mixed>|null $completed_milestones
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

    protected $casts = ['completed_milestones' => 'array', 'is_public' => 'boolean'];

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
