<?php

namespace App\Models;

use App\Casts\StagedAwareJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $milestone_unlock_id
 * @property string $recipe_id
 * @property array<string, mixed> $body
 */
class StagedRecipe extends Model
{
    protected $fillable = ['milestone_unlock_id', 'recipe_id', 'body'];

    protected $casts = ['body' => StagedAwareJson::class];

    /** @return BelongsTo<MilestoneUnlock, $this> */
    public function milestoneUnlock(): BelongsTo
    {
        return $this->belongsTo(MilestoneUnlock::class);
    }
}
