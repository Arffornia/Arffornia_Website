<?php

namespace App\Http\Resources;

use App\Models\Milestone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One milestone with its unlocks (and their recipes) and requirements, in the request's locale
 * (the mod's ArfforniaApiDtos.MilestoneDetails).
 *
 * @property Milestone $resource
 */
class MilestoneDetailsResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $milestone = $this->resource->loadMissing(['unlocks.recipe', 'requirements', 'stage']);
        $localized = $milestone->inLocale();
        if ($milestone->stage) {
            $localized->setRelation('stage', $milestone->stage->inLocale());
        }
        $data = $localized->toArray();

        if ($milestone->stage) {
            $data['stage_number'] = $milestone->stage->number;
        }

        return $data;
    }
}
