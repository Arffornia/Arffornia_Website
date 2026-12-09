<?php

namespace App\Models;

use App\Models\Concerns\HasFrenchText;
use App\Progression\Keys;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string|null $key
 * @property string $name
 * @property string|null $name_fr
 * @property string $description
 * @property int $stage_id
 * @property int $reward_progress_points
 * @property int $is_root
 * @property string $icon_type
 *
 * @method static \Database\Factories\MilestoneFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone query()
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereIconType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereIsRoot($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereRewardProgressPoints($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereStageId($value)
 *
 * @property int $x
 * @property int $y
 * @property-read Collection<int, MilestoneRequirement> $requirements
 * @property-read int|null $requirements_count
 * @property-read Collection<int, MilestoneUnlock> $unlocks
 * @property-read int|null $unlocks_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Milestone whereX($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Milestone whereY($value)
 *
 * @mixin \Eloquent
 */
class Milestone extends Model
{
    use HasFactory, HasFrenchText;

    /** @var list<string> */
    protected array $frenchText = ['name', 'description'];

    public $timestamps = false;

    protected $fillable = [
        'name',
        'description',
        'stage_id',
        'reward_progress_points',
        'icon_type',
        'x',
        'y',
        'graph_id',
        'key',
        'effort',
        'power',
        'source',
        'name_fr',
        'description_fr',
    ];

    protected $casts = [
        'power' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Milestone $milestone) {
            if ($milestone->key === null && $milestone->name !== null) {
                $milestone->key = Keys::forNewMilestone($milestone);
            }
        });
    }

    /** @return HasMany<MilestoneUnlock, $this> */
    public function unlocks(): HasMany
    {
        return $this->hasMany(MilestoneUnlock::class)->orderBy('display_name', 'asc');
    }

    /** @return HasMany<MilestoneRequirement, $this> */
    public function requirements(): HasMany
    {
        return $this->hasMany(MilestoneRequirement::class)->orderBy('display_name', 'asc');
    }

    /** @return BelongsTo<Stage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class, 'stage_id');
    }

    /**
     * Get the progressions that have this milestone as their current target.
     */
    public function progressions(): HasMany
    {
        return $this->hasMany(Progression::class, 'current_milestone_id');
    }

    public function graph()
    {
        return $this->belongsTo(ProgressionGraph::class, 'graph_id');
    }
}
