<?php

namespace App\Http\Controllers;

use App\Models\Milestone;
use App\Models\MilestoneClosure;
use App\Models\MilestoneRequirement;
use App\Models\MilestoneUnlock;
use App\Models\ProgressionGraph;
use App\Models\Recipe;
use App\Models\Stage;
use App\Progression\ProgressionVisibility;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class StagesController extends Controller
{
    private UserService $userService;

    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
    }

    /**
     * Return the all stages information
     *
     * @return array
     */
    private function stagesList()
    {
        return Stage::all()->map(fn ($stage) => ['id' => $stage->id, 'number' => $stage->number]);
    }

    /**
     * Get player stages information
     *
     * @return array
     */
    private function playerStagesInfo(string $playerUuid)
    {
        $user = $this->userService->getUserByUuid($playerUuid);
        if (! $user) {
            abort(404, __('api.user.not_found'));
        }

        $user->load('activeProgression');
        $progression = $user->activeProgression;
        if (! app(ProgressionVisibility::class)->canSee($progression)) {
            abort(404, __('api.user.not_found'));
        }

        return [
            'stages' => $this->stagesList(),
            'graphs' => ProgressionGraph::all()->map(function ($graph) {
                return [
                    'id' => $graph->id,
                    'name' => $graph->localized('name'),
                    'icon_item_id' => $graph->icon_item_id,
                    'categories' => $graph->categories ?? [],
                ];
            }),
            'milestones' => Milestone::with(['stage', 'unlocks'])->get()->map(function ($milestone) {
                $stageNumber = $milestone->stage ? $milestone->stage->number : 1;
                $firstUnlock = $milestone->unlocks->first();

                return [
                    'id' => $milestone->id,
                    'graph_id' => $milestone->graph_id,
                    'icon_type' => $milestone->icon_type,
                    'x' => $milestone->x,
                    'y' => $milestone->y,
                    'stage_number' => $stageNumber,
                    'first_unlock_image_url' => $firstUnlock ? $firstUnlock->image_url : null,
                    'first_unlock_item_id' => $firstUnlock ? $firstUnlock->item_id : null,
                ];
            }),
            'milestone_closure' => MilestoneClosure::all()->map(function ($closure) {
                return [
                    'milestone_id' => $closure->milestone_id,
                    'descendant_id' => $closure->descendant_id,
                ];
            }),
            'playerProgress' => [
                'completed_milestones' => $progression->completed_milestones ?? [],
                'current_target_id' => $progression->current_milestone_id ?? null,
                // A player who never joined the server has no progression yet.
                'max_stage_number' => $progression?->maxStage?->number ?? 1,
            ],
        ];
    }

    /**
     * Get player stage information as JSON
     *
     * @param  int  $playerUuid
     * @return JsonResponse
     */
    public function playerStagesJson($playerUuid)
    {
        return response()->json($this->playerStagesInfo($playerUuid));
    }

    /**
     * Get detailed information for a single milestone, including its unlocks and requirements.
     */
    public function getMilestoneById(Milestone $milestone): JsonResponse
    {
        $milestone->load(['unlocks.recipe', 'requirements', 'stage']);
        $localized = $milestone->inLocale();
        if ($milestone->stage) {
            $localized->setRelation('stage', $milestone->stage->inLocale());
        }
        $responseData = $localized->toArray();

        if ($milestone->stage) {
            $responseData['stage_number'] = $milestone->stage->number;
        }

        return response()->json($responseData);
    }

    /** Old links to a player's tree (the page before the progression viewer). */
    public function redirectPlayerStages(string $playerUuid): RedirectResponse
    {
        $user = $this->userService->getUserByUuid($playerUuid);
        abort_if($user === null, 404, __('api.user.not_found'));

        return redirect()->route('progression.player', ['playerName' => $user->name], Response::HTTP_FOUND);
    }

    /**
     * Store a new unlock for a milestone, sent from the in-game admin command.
     * This will also create the associated custom recipe.
     */
    public function storeUnlockFromGame(Request $request, Milestone $milestone): JsonResponse
    {
        $data = $request->validate([
            'item_id' => 'required|string|max:255',
            'display_name' => 'required|string|max:255',
            'image_path' => 'required|string|max:255',
            'recipes_to_ban' => 'present|array',
            'recipes_to_ban.*' => 'string|distinct',

            'ingredients' => 'required|array',
            'result' => 'required|array',
            'machine' => 'nullable|string|max:191',
            'energy' => 'nullable|integer|min:0',
            'time' => 'nullable|integer|min:0',
        ]);

        $existingUnlock = $milestone->unlocks()->where('item_id', $data['item_id'])->first();

        if ($existingUnlock) {
            return response()->json([
                'message' => __('api.stages.unlock_exists'),
                'unlock' => $existingUnlock,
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

            return response()->json($unlock, Response::HTTP_CREATED);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to store unlock and recipe from game command.', ['exception' => $e->getMessage()]);

            return response()->json(['message' => __('api.stages.unlock_create_failed')], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Overwrites all requirements for a milestone based on data from an in-game command.
     */
    public function setRequirementsFromGame(Request $request, Milestone $milestone): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'requirements' => 'present|array',
            'requirements.*.item_id' => 'required|string',
            'requirements.*.display_name' => 'required|string',
            'requirements.*.amount' => 'required|integer|min:1',
            'requirements.*.image_path' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $data = $validator->validated();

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
    public function moveMilestoneItem(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'from_milestone_id' => 'required|integer|exists:milestones,id',
            'to_milestone_id' => 'required|integer|exists:milestones,id|different:from_milestone_id',
            'item_id' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $data = $validator->validated();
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
