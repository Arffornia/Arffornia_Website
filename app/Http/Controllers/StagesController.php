<?php

namespace App\Http\Controllers;

use App\Progression\ProgressionVisibility;

use Illuminate\Support\Facades\Log;
use App\Models\Stage;
use App\Models\Milestone;
use Illuminate\Http\Request;
use App\Services\UserService;
use App\Models\MilestoneUnlock;
use App\Services\StagesService;
use App\Models\MilestoneClosure;
use Illuminate\Http\JsonResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

use App\Models\MilestoneRequirement;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

use App\Models\Recipe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StagesController extends Controller
{
    private StagesService $stagesService;
    private UserService $userService;


    public function __construct(StagesService $stagesService, UserService $userService)
    {
        $this->stagesService = $stagesService;
        $this->userService = $userService;
    }

    /**
     * Return the all stages information
     *
     * @return  array
     */
    private function stagesList()
    {
        return Stage::all()->map(fn ($stage) => ['id' => $stage->id, 'number' => $stage->number]);
    }

    private function getStagesInfo()
    {
        $isAdmin = auth()->check() && auth()->user()->hasRole('admin');

        return [
            'stages' => $this->stagesList(),
            'milestones' => Milestone::with(['stage', 'unlocks'])->get()->map(function ($milestone) {
                $firstUnlock = $milestone->unlocks->first();
                return [
                    'id' => $milestone->id,
                    'name' => $milestone->localized('name'),
                    'stage_id' => $milestone->stage_id,
                    'graph_id' => $milestone->graph_id,
                    'icon_type' => $milestone->icon_type,
                    'x' => $milestone->x,
                    'y' => $milestone->y,
                    'stage_number' => $milestone->stage ? $milestone->stage->number : 1,
                    'first_unlock_image_url' => $firstUnlock ? $firstUnlock->image_url : null,
                    'first_unlock_item_id' => $firstUnlock ? $firstUnlock->item_id : null,
                ];
            }),
            'milestone_closure' => MilestoneClosure::all(),
            'isAdmin' => $isAdmin,
            'graphs' => \App\Models\ProgressionGraph::all()->map(function ($graph) {
                return [
                    'id' => $graph->id,
                    'name' => $graph->localized('name'),
                    'icon_item_id' => $graph->icon_item_id,
                    'categories' => $graph->categories ?? [],
                ];
            }),
        ];
    }


    /**
     * Exports all progression-related data into a single JSON response.
     * This includes stages, milestones with their requirements and unlocks (including recipes),
     * and the links between milestones.
     *
     * @return JsonResponse
     */
    public function exportStages(): JsonResponse
    {
        return response()->json([
            'graphs' => \App\Models\ProgressionGraph::all(),
            'stages' => Stage::orderBy('number')->get(),
            'milestones' => Milestone::with(['requirements', 'unlocks.recipe'])->get(),
            'milestone_closure' => MilestoneClosure::all(),
        ]);
    }

    /**
     * Imports progression data from a JSON file, replacing all existing data.
     * This operation is transactional; it will either fully succeed or fail without
     * leaving the database in a partially updated state.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function importStages(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'graphs' => 'required|array',
            'stages' => 'required|array',
            'milestones' => 'required|array',
            'milestone_closure' => 'present|array',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => __('api.stages.import_invalid'), 'errors' => $validator->errors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $data = $validator->validated();
        Log::info('Starting import process (v7 - Final with Graphs).', [
            'graph_count' => count($data['graphs']),
            'stage_count' => count($data['stages']),
            'milestone_count' => count($data['milestones'])
        ]);

        DB::beginTransaction();
        try {
            Schema::disableForeignKeyConstraints();
            Log::info('Foreign key constraints disabled.');

            $tablesToTruncate = ['recipes', 'milestone_unlocks', 'milestone_requirements', 'milestone_closure'];
            foreach ($tablesToTruncate as $table) {
                DB::table($table)->truncate();
            }
            Log::info('Relation tables truncated.');

            // Sync Graphs First
            $allGraphIdsInFile = collect($data['graphs'])->pluck('id')->all();
            foreach ($data['graphs'] as $graphData) {
                $cleanGraph = collect($graphData)->except(['created_at', 'updated_at'])->toArray();
                \App\Models\ProgressionGraph::updateOrCreate(['id' => $graphData['id']], $cleanGraph);
            }
            Log::info('Graphs processed.');

            // Sync Stages
            foreach ($data['stages'] as $stageData) {
                Stage::updateOrCreate(['id' => $stageData['id']], collect($stageData)->except(['created_at', 'updated_at'])->toArray());
            }
            Log::info('Stages processed.');

            $allMilestoneIdsInFile = collect($data['milestones'])->pluck('id')->all();
            $existingMilestoneIds = Milestone::whereIn('id', $allMilestoneIdsInFile)->pluck('id')->all();

            $milestonesToUpdate = [];
            $milestonesToCreate = [];

            foreach ($data['milestones'] as $milestoneData) {
                $cleanData = collect($milestoneData)->except(['requirements', 'unlocks', 'created_at', 'updated_at'])->toArray();
                if (in_array($milestoneData['id'], $existingMilestoneIds)) {
                    $milestonesToUpdate[] = $cleanData;
                } else {
                    $milestonesToCreate[] = $cleanData;
                }
            }

            if (!empty($milestonesToUpdate)) {
                foreach ($milestonesToUpdate as $ms) {
                    Milestone::where('id', $ms['id'])->update($ms);
                }
            }

            if (!empty($milestonesToCreate)) {
                Milestone::insert($milestonesToCreate);
            }

            Log::info('Milestones table updated/created.', ['updated' => count($milestonesToUpdate), 'created' => count($milestonesToCreate)]);


            $allRequirementsForInsert = [];
            foreach ($data['milestones'] as $milestoneData) {
                if (!empty($milestoneData['requirements'])) {
                    foreach ($milestoneData['requirements'] as $req) {
                        $requirementData = collect($req)->except(['id', 'image_url', 'created_at', 'updated_at'])->all();
                        $requirementData['milestone_id'] = $milestoneData['id'];
                        $allRequirementsForInsert[] = $requirementData;
                    }
                }
            }
            if (!empty($allRequirementsForInsert)) {
                MilestoneRequirement::insert($allRequirementsForInsert);
            }

            Log::info('All Requirements re-created.', ['count' => count($allRequirementsForInsert)]);

            $unlockCount = 0;
            $recipeCount = 0;

            foreach ($data['milestones'] as $milestoneData) {
                if (!empty($milestoneData['unlocks'])) {
                    foreach ($milestoneData['unlocks'] as $unlock) {
                        $recipeInfo = $unlock['recipe'] ?? null;

                        $unlockToCreate = collect($unlock)->except(['id', 'recipe', 'image_url', 'created_at', 'updated_at'])->all();
                        $unlockToCreate['milestone_id'] = $milestoneData['id'];

                        $createdUnlock = MilestoneUnlock::create($unlockToCreate);
                        $unlockCount++;

                        if ($recipeInfo) {
                            $recipeToCreate = collect($recipeInfo)->except(['id', 'created_at', 'updated_at'])->all();
                            $recipeToCreate['milestone_unlock_id'] = $createdUnlock->id;
                            Recipe::create($recipeToCreate);
                            $recipeCount++;
                        }
                    }
                }
            }

            Log::info('All Unlocks and Recipes re-created.', ['unlocks' => $unlockCount, 'recipes' => $recipeCount]);

            if (!empty($data['milestone_closure'])) {
                $closuresToInsert = collect($data['milestone_closure'])->map(function ($closure) {
                    return collect($closure)->except('id')->all();
                })->all();
                MilestoneClosure::insert($closuresToInsert);
            }
            Log::info('MilestoneClosure data inserted.', ['count' => count($data['milestone_closure'])]);


            Milestone::whereNotIn('id', $allMilestoneIdsInFile)->whereDoesntHave('progressions')->delete();
            Stage::whereNotIn('id', collect($data['stages'])->pluck('id'))->whereDoesntHave('progressions')->delete();
            \App\Models\ProgressionGraph::whereNotIn('id', $allGraphIdsInFile)->delete();
            Log::info('Old, unused data cleaned up.');

            $tablesWithSequences = ['stages', 'milestones', 'milestone_requirements', 'milestone_unlocks', 'recipes', 'milestone_closure', 'progression_graphs'];
            foreach ($tablesWithSequences as $table) {
                $maxId = DB::table($table)->max('id');
                if ($maxId) {
                    DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), ?, true)", [$maxId]);
                } else {
                    DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), 1, false)");
                }
            }

            Log::info('PostgreSQL sequences have been reset.');

            Schema::enableForeignKeyConstraints();
            DB::commit();
            Log::info('Import transaction committed successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            Schema::enableForeignKeyConstraints();
            Log::error('An error occurred during import. Operation rolled back.', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            report($e);

            return response()->json(['message' => __('api.stages.import_failed'), 'error' => $e->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json(['message' => __('api.stages.imported')]);
    }

    /**
     * Get player stages information
     *
     * @param  string  $playerUuid
     * @return array
     */
    private function playerStagesInfo(string $playerUuid)
    {
        $user = $this->userService->getUserByUuid($playerUuid);
        if (!$user) {
            abort(404, __('api.user.not_found'));
        }

        $user->load('activeProgression');
        $progression = $user->activeProgression;
        if (!app(ProgressionVisibility::class)->canSee($progression)) {
            abort(404, __('api.user.not_found'));
        }

        return [
            // The page template reads it too (pages.stages), not only the mod.
            'stages' => $this->stagesList(),
            'graphs' => \App\Models\ProgressionGraph::all()->map(function ($graph) {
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
                'max_stage_number' => $progression?->maxStage?->number ?? 1
            ]
        ];
    }
    /**
     * Get all stages information as JSON
     *
     * @return JsonResponse
     */
    public function stagesJson()
    {
        return response()->json($this->getStagesInfo());
    }

    /**
     * Get player stage information as JSON
     *
     * @param int $playerUuid
     * @return JsonResponse
     */
    public function playerStagesJson($playerUuid)
    {
        return response()->json($this->playerStagesInfo($playerUuid));
    }

    public function storeGraph(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'name_fr' => 'nullable|string|max:255',
            'icon_item_id' => 'required|string|max:255',
            'categories' => 'nullable|array'
        ]);

        $graph = \App\Models\ProgressionGraph::create($data);
        return response()->json($graph, Response::HTTP_CREATED);
    }

    public function updateGraph(Request $request, \App\Models\ProgressionGraph $graph): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'name_fr' => 'nullable|string|max:255',
            'icon_item_id' => 'required|string|max:255',
            'categories' => 'nullable|array'
        ]);

        $graph->update($data);
        return response()->json($graph);
    }

    public function destroyGraph(\App\Models\ProgressionGraph $graph): JsonResponse
    {
        if ($graph->milestones()->exists()) {
            return response()->json(['message' => __('api.stages.graph_not_empty')], Response::HTTP_CONFLICT);
        }
        $graph->delete();
        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Get detailed information for a single milestone, including its unlocks and requirements.
     *
     * @param Milestone $milestone
     * @return JsonResponse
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

    /**
     * Update a milestone
     *
     * @param Request $request
     * @param Milestone $milestone
     * @return JsonResponse
     */
    public function updateMilestone(Request $request, Milestone $milestone)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'name_fr' => 'nullable|string|max:255',
            'description' => 'required|string',
            'description_fr' => 'nullable|string',
            'reward_progress_points' => 'required|integer|min:0',
            'stage_id' => 'sometimes|required|integer|exists:stages,id',
            'graph_id' => 'sometimes|required|integer|exists:progression_graphs,id'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $milestone->update($validator->validated());

        return response()->json($milestone->inLocale());
    }

    /**
     * Load stages view
     *
     * @return View
     */
    public function loadStagesView(): View|RedirectResponse
    {
        if (self::viewerEnabled()) {
            return redirect()->route('progression', status: Response::HTTP_FOUND);
        }

        return view('pages.stages', $this->getStagesInfo());
    }

    /**
     * Load player stage view
     *
     * @param int $playerUuid
     * @return View
     */
    public function loadPlayerStageView($playerUuid): View|RedirectResponse
    {
        if (self::viewerEnabled()) {
            $user = $this->userService->getUserByUuid($playerUuid);
            abort_if($user === null, 404, __('api.user.not_found'));

            return redirect()->route('progression.player', ['playerName' => $user->name], Response::HTTP_FOUND);
        }

        return view('pages.stages', $this->playerStagesInfo($playerUuid));
    }

    /** The graph viewer replaces this page wherever it is on; production keeps the old page until then. */
    private static function viewerEnabled(): bool
    {
        return in_array(config('progression.viewer'), ['fixture', 'api'], true);
    }

    /**
     * Store a new milestone.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function storeMilestone(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'name_fr' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'description_fr' => 'nullable|string',
            'stage_id' => 'required|integer|exists:stages,id',
            'graph_id' => 'required|integer|exists:progression_graphs,id',
            'icon_type' => 'required|string|in:tech,pipe,magic,default',
            'x' => 'required|integer',
            'y' => 'required|integer',
            'reward_progress_points' => 'required|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $milestone = $this->stagesService->createMilestone($validator->validated());

        return response()->json($milestone, Response::HTTP_CREATED);
    }

    /**
     * Delete a milestone.
     *
     * @param Milestone $milestone
     * @return JsonResponse
     */
    public function destroyMilestone(Milestone $milestone): JsonResponse
    {
        $this->stagesService->deleteMilestone($milestone->id);
        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Store a new milestone link.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function storeLink(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'source_id' => 'required|integer|exists:milestones,id',
            'target_id' => 'required|integer|exists:milestones,id|different:source_id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $result = $this->stagesService->createLink(
            $validator->validated()['source_id'],
            $validator->validated()['target_id']
        );

        if (!$result['success']) {
            return response()->json(['message' => $result['message']], Response::HTTP_CONFLICT);
        }

        return response()->json($result['link'], Response::HTTP_CREATED);
    }

    /**
     * Delete a milestone link.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function destroyLink(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'source_id' => 'required|integer|exists:milestones,id',
            'target_id' => 'required|integer|exists:milestones,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $deleted = $this->stagesService->deleteLink(
            $validator->validated()['source_id'],
            $validator->validated()['target_id']
        );

        if (!$deleted) {
            return response()->json(['message' => __('api.stages.link_not_found')], Response::HTTP_NOT_FOUND);
        }

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Provides a lean JSON response specifically for the NeoForge mod.
     * Contains only the data necessary for the mod to function, like the banned recipe list.
     *
     * @return JsonResponse
     */
    public function getProgressionConfigForMod(): JsonResponse
    {
        $bannedRecipes = MilestoneUnlock::pluck('recipes_to_ban')
            ->flatten()
            ->unique()
            ->values()
            ->all();

        return response()->json([
            'banned_recipes' => $bannedRecipes
        ]);
    }

    /**
     * Update the position of a milestone.
     *
     * @param Request $request
     * @param Milestone $milestone
     * @return JsonResponse
     */
    public function updateMilestonePosition(Request $request, Milestone $milestone): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'x' => 'required|integer',
            'y' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $milestone->update($validator->validated());

        return response()->json($milestone->inLocale());
    }

    public function storeUnlock(Request $request, Milestone $milestone): JsonResponse
    {
        $data = $request->validate([
            'item_id' => 'required|string',
            'display_name' => 'nullable|string',
            'recipes_to_ban' => 'required|array',
            'recipes_to_ban.*' => 'string|distinct',
            'shop_price' => 'nullable|integer',
            'image_path' => 'nullable|string',
        ]);

        $unlock = $milestone->unlocks()->create($data);
        return response()->json($unlock, Response::HTTP_CREATED);
    }

    public function updateUnlock(Request $request, MilestoneUnlock $unlock): JsonResponse
    {
        $data = $request->validate([
            'item_id' => 'required|string',
            'display_name' => 'nullable|string',
            'recipes_to_ban' => 'required|array',
            'recipes_to_ban.*' => 'string|distinct',
            'shop_price' => 'nullable|integer',
            'image_path' => 'nullable|string',
        ]);

        $unlock->update($data);
        return response()->json($unlock);
    }

    public function destroyUnlock(MilestoneUnlock $unlock): JsonResponse
    {
        $unlock->delete();
        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    public function storeRequirement(Request $request, Milestone $milestone): JsonResponse
    {
        $data = $request->validate([
            'item_id' => 'required|string',
            'display_name' => 'nullable|string',
            'amount' => 'required|integer|min:1',
            'image_path' => 'nullable|string',
        ]);

        $requirement = $milestone->requirements()->create($data);
        return response()->json($requirement, Response::HTTP_CREATED);
    }

    public function updateRequirement(Request $request, MilestoneRequirement $requirement): JsonResponse
    {
        $data = $request->validate([
            'item_id' => 'required|string',
            'display_name' => 'nullable|string',
            'amount' => 'required|integer|min:1',
            'image_path' => 'nullable|string',
        ]);

        $requirement->update($data);
        return response()->json($requirement);
    }

    public function destroyRequirement(MilestoneRequirement $requirement): JsonResponse
    {
        $requirement->delete();
        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Store a new stage.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function storeStage(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'name_fr' => 'nullable|string|max:255',
            'description' => 'required|string',
            'description_fr' => 'nullable|string',
            'reward_progress_points' => 'required|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validatedData = $validator->validated();

        $validatedData['number'] = $this->stagesService->getNextStageNumber();

        $stage = $this->stagesService->createStage($validatedData);

        return response()->json($stage, Response::HTTP_CREATED);
    }


    /**
     * Delete a stage.
     *
     * @param Stage $stage
     * @return JsonResponse
     */
    public function destroyStage(Stage $stage): JsonResponse
    {
        $result = $this->stagesService->deleteStage($stage);

        if (!$result['success']) {
            return response()->json(['message' => $result['message']], Response::HTTP_CONFLICT);
        }

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Store a new unlock for a milestone, sent from the in-game admin command.
     * This will also create the associated custom recipe.
     *
     * @param Request $request
     * @param Milestone $milestone
     * @return JsonResponse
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
                'unlock' => $existingUnlock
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

            $recipeType = 'arffornia:' . str_replace(':', '_', $unlock->item_id) . '_recipe';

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
     *
     * @param Request $request
     * @param Milestone $milestone
     * @return JsonResponse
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
                if (!empty($data['requirements'])) {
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
                'error' => $e->getMessage()
            ]);
            return response()->json(['message' => __('api.internal_error')], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'message' => __('api.stages.requirements_updated'),
            'total_items' => count($data['requirements'])
        ]);
    }

    /**
     * Moves a milestone item (unlock or requirement) from one milestone to another.
     *
     * @param Request $request
     * @return JsonResponse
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

            if (!$unlock) {
                $requirement = MilestoneRequirement::where('milestone_id', $fromMilestoneId)->where('item_id', $itemId)->first();
            }

            if (!$unlock && !$requirement) {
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
                ])
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to move milestone item: " . $e->getMessage());
            return response()->json(['message' => __('api.stages.item_move_failed', ['error' => $e->getMessage()])], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
