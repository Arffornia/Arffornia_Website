<?php

namespace App\Http\Controllers;

use App\Http\Resources\MilestoneDetailsResource;
use App\Models\Milestone;

class MilestoneDetailsController extends Controller
{
    public function show(Milestone $milestone): MilestoneDetailsResource
    {
        return new MilestoneDetailsResource($milestone);
    }
}
