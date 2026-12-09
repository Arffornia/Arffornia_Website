<?php

namespace App\Http\Controllers;

use App\Http\Requests\MoveMilestoneItemRequest;
use App\Http\Requests\SetGameRequirementsRequest;
use App\Http\Requests\StoreGameUnlockRequest;
use App\Http\Resources\MilestoneUnlockResource;
use App\Models\Milestone;
use App\Models\MilestoneRequirement;
use App\Models\MilestoneUnlock;
use App\Models\Recipe;
use App\Models\StagedRecipe;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** The in-game `/progression` admin commands of the mod, which edit the draft tables directly. */
class GameMilestoneEditController extends Controller
{
    /**
     * Store a new unlock for a milestone, sent from the in-game admin command.
     * This will also create the associated custom recipe.
     */
    public function storeUnlock(StoreGameUnlockRequest $request, Milestone $milestone): JsonResponse
    {
        $data = $request->validated();

        $existingUnlock = $milestone->unlocks()->where('item_id', $data['item_id'])->first();

        if ($existingUnlock) {
            return response()->json([
                'message' => __('api.stages.unlock_exists'),
                'unlock' => new MilestoneUnlockResource($existingUnlock),
            ], Response::HTTP_CONFLICT);
        }

        try {
            DB::beginTransaction();

            $unlock = $milestone->unlocks()->create([
                'item_id' => $data['item_id'],
                'display_name' => $data['display_name'],
                'recipes_to_ban' => $data['recipes_to_ban'],
                'shop_price' => null,
            ]);

            $recipeType = 'arffornia:'.str_replace(':', '_', $unlock->item_id).'_recipe';

            Recipe::create([
                'milestone_unlock_id' => $unlock->id,
                'type' => $recipeType,
                'ingredients' => $data['ingredients'],
                'result' => $data['result'],
                'machine' => $data['machine'] ?? null,
                'energy' => $data['energy'] ?? 0,
                'time' => $data['time'] ?? 0,
            ]);

            DB::commit();

            $unlock->load('recipe');

            return (new MilestoneUnlockResource($unlock))->response()->setStatusCode(Response::HTTP_CREATED);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to store unlock and recipe from game command.', ['exception' => $e->getMessage()]);

            return response()->json(['message' => __('api.stages.unlock_create_failed')], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Overwrites all requirements for a milestone based on data from an in-game command.
     */
    public function setRequirements(SetGameRequirementsRequest $request, Milestone $milestone): JsonResponse
    {
        $data = $request->validated();

        try {
            DB::transaction(function () use ($milestone, $data) {
                // Delete all existing requirements for this milestone
                $milestone->requirements()->delete();

                // Create the new requirements from the provided data
                if (! empty($data['requirements'])) {
                    $requirements = array_map(function ($req) {
                        unset($req['image_path']);

                        return $req;
                    }, $data['requirements']);
                    $milestone->requirements()->createMany($requirements);
                }
            });
        } catch (\Exception $e) {
            Log::error('Failed to set milestone requirements from game.', [
                'milestone_id' => $milestone->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => __('api.internal_error')], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'message' => __('api.stages.requirements_updated'),
            'total_items' => count($data['requirements']),
        ]);
    }

    /**
     * Moves a milestone item (unlock or requirement) from one milestone to another.
     */
    public function moveItem(MoveMilestoneItemRequest $request): JsonResponse
    {
        $data = $request->validated();
        $fromMilestoneId = $data['from_milestone_id'];
        $toMilestoneId = $data['to_milestone_id'];
        $itemId = $data['item_id'];

        try {
            DB::beginTransaction();

            $unlock = MilestoneUnlock::where('milestone_id', $fromMilestoneId)->where('item_id', $itemId)->with('recipe')->first();
            $requirement = null;

            if (! $unlock) {
                $requirement = MilestoneRequirement::where('milestone_id', $fromMilestoneId)->where('item_id', $itemId)->first();
            }

            if (! $unlock && ! $requirement) {
                throw new \Exception('Item not found on the source milestone.');
            }

            if ($unlock) {
                $oldRecipe = $unlock->recipe;

                $newUnlock = $unlock->replicate();
                $newUnlock->milestone_id = $toMilestoneId;
                $newUnlock->save();

                if ($oldRecipe) {
                    $oldRecipe->milestone_unlock_id = $newUnlock->id;
                    $oldRecipe->save();
                }
                StagedRecipe::where('milestone_unlock_id', $unlock->id)->update(['milestone_unlock_id' => $newUnlock->id]);

                $unlock->delete();
                $movedItemType = __('api.stages.item_type.unlock');
            } else {
                $newRequirement = $requirement->replicate();
                $newRequirement->milestone_id = $toMilestoneId;
                $newRequirement->save();

                $requirement->delete();
                $movedItemType = __('api.stages.item_type.requirement');
            }

            DB::commit();

            return response()->json([
                'message' => __('api.stages.item_moved', [
                    'type' => $movedItemType,
                    'item' => $itemId,
                    'from' => $fromMilestoneId,
                    'to' => $toMilestoneId,
                ]),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to move milestone item: '.$e->getMessage());

            return response()->json(['message' => __('api.stages.item_move_failed', ['error' => $e->getMessage()])], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
