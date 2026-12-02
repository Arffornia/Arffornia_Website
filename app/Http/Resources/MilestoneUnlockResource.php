<?php

namespace App\Http\Resources;

use App\Models\MilestoneUnlock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property MilestoneUnlock $resource */
class MilestoneUnlockResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return $this->resource->toArray();
    }
}
