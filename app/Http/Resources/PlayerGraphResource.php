<?php

namespace App\Http\Resources;

use App\Models\Milestone;
use App\Models\MilestoneClosure;
use App\Models\Progression;
use App\Models\ProgressionGraph;
use App\Models\Stage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The whole draft tree with one player's progress, in the shape the mod reads (ArfforniaApiDtos.GraphData).
 *
 * @property Progression|null $resource
 */
class PlayerGraphResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $progression = $this->resource;

        return [
            'stages' => Stage::all()->map(fn (Stage $stage) => ['id' => $stage->id, 'number' => $stage->number]),
            'graphs' => ProgressionGraph::all()->map(fn (ProgressionGraph $graph) => [
                'id' => $graph->id,
                'name' => $graph->localized('name'),
                'icon_item_id' => $graph->icon_item_id,
                'categories' => $graph->categories ?? [],
            ]),
            'milestones' => Milestone::with(['stage', 'unlocks'])->get()->map(function (Milestone $milestone) {
                $firstUnlock = $milestone->unlocks->first();

                return [
                    'id' => $milestone->id,
                    'graph_id' => $milestone->graph_id,
                    'icon_type' => $milestone->icon_type,
                    'x' => $milestone->x,
                    'y' => $milestone->y,
                    'stage_number' => $milestone->stage ? $milestone->stage->number : 1,
                    'first_unlock_image_url' => $firstUnlock?->image_url,
                    'first_unlock_item_id' => $firstUnlock?->item_id,
                ];
            }),
            'milestone_closure' => MilestoneClosure::all()->map(fn (MilestoneClosure $closure) => [
                'milestone_id' => $closure->milestone_id,
                'descendant_id' => $closure->descendant_id,
            ]),
            'playerProgress' => [
                'completed_milestones' => $progression->completed_milestones ?? [],
                'current_target_id' => $progression->current_milestone_id ?? null,
                // A player who never joined the server has no progression yet.
                'max_stage_number' => $progression?->maxStage->number ?? 1,
            ],
        ];
    }
}
