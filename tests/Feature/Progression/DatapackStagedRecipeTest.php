<?php

namespace Tests\Feature\Progression;

use App\Models\Milestone;
use App\Models\MilestoneUnlock;
use App\Models\Recipe;
use App\Models\StagedRecipe;
use App\Progression\ModelDiff;
use App\Services\RecipeDatapackService;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Keystone originals locked in place by the mod's `arffornia:staged` wrapper (docs locked-recipes plan step 4):
 * the snapshot carries the wrapped body, the site stores it and writes it at the original's path.
 */
class DatapackStagedRecipeTest extends ProgressionTestCase
{
    private const WATER_WHEEL = 'create:crafting/kinetics/water_wheel';

    private const WATER_WHEEL_PATH = 'data/create/recipe/crafting/kinetics/water_wheel.json';

    private const GATE = 'arffornia:milestone/tutorial/first_power';

    private static function innerRecipe(): array
    {
        return [
            'type' => 'minecraft:crafting_shaped',
            'category' => 'misc',
            'key' => ['P' => ['tag' => 'minecraft:planks'], 'S' => ['item' => 'create:shaft']],
            'pattern' => ['PPP', 'PSP', 'PPP'],
            'result' => ['count' => 1, 'id' => 'create:water_wheel'],
        ];
    }

    private static function wrapper(array $overrides = []): array
    {
        return ['id' => self::WATER_WHEEL, 'body' => array_merge([
            'type' => 'arffornia:staged',
            'gate' => self::GATE,
            'title' => ['en' => 'First power', 'fr' => 'Première énergie'],
            'recipe' => self::innerRecipe(),
        ], $overrides)];
    }

    private static function document(array $wrappers, array $bans = [], array $extraMilestones = []): array
    {
        return [
            'schema_version' => 1,
            'version' => 0,
            'status' => 'draft',
            'stages' => [['number' => 1, 'name' => ['en' => 'Stage 1'], 'threshold' => 0.8, 'module' => []]],
            'graphs' => [['key' => 'tutorial', 'name' => ['en' => 'Tutorial'], 'mod_id' => null, 'branch' => 'neutral']],
            'milestones' => [[
                'key' => 'tutorial/first_power',
                'graph' => 'tutorial',
                'stage' => 1,
                'title' => ['en' => 'First power', 'fr' => 'Première énergie'],
                'requires' => [],
                'validation' => ['type' => 'deliver', 'items' => [['item' => 'create:water_wheel', 'count' => 1]]],
                'unlocks' => [[
                    'item' => 'create:water_wheel',
                    'gate_mode' => 'crafting',
                    'recipes_to_ban' => $bans,
                    'recipe' => null,
                    'recipes' => $wrappers,
                    'shop_price' => null,
                ]],
                'source' => 'tool',
            ], ...$extraMilestones],
        ];
    }

    private function import(array $document): TestResponse
    {
        return $this->asService('admin')->putJson('/api/progression/drafts/current', ['document' => $document]);
    }

    /** @return array<string, array<mixed>> as the mod reads them: decoded from the JSON written in the zip */
    private function packFiles(): array
    {
        return json_decode(json_encode(app(RecipeDatapackService::class)->files(), JSON_THROW_ON_ERROR), true);
    }

    public function test_imported_water_wheel_wrapper_is_written_at_the_original_path_as_a_staged_recipe(): void
    {
        $this->import(self::document([self::wrapper()]))->assertOk();

        $files = $this->packFiles();

        $this->assertSame(self::wrapper()['body'], $files[self::WATER_WHEEL_PATH]);
    }

    public function test_built_zip_holds_the_staged_body_and_no_ban_at_the_wrapped_path(): void
    {
        $this->import(self::document([self::wrapper()], [self::WATER_WHEEL]))->assertOk();

        $zip = new \ZipArchive;
        $path = tempnam(sys_get_temp_dir(), 'pack');
        file_put_contents($path, app(RecipeDatapackService::class)->build());
        $zip->open($path);
        $entry = json_decode((string) $zip->getFromName(self::WATER_WHEEL_PATH), true);
        $zip->close();
        unlink($path);

        $this->assertSame(['arffornia:staged', self::GATE], [$entry['type'] ?? null, $entry['gate'] ?? null]);
    }

    public function test_a_ban_elsewhere_on_a_wrapped_id_yields_the_wrapper(): void
    {
        $other = [
            'key' => 'tutorial/other', 'graph' => 'tutorial', 'stage' => 1, 'title' => ['en' => 'Other'], 'requires' => [],
            'validation' => null, 'source' => 'tool',
            'unlocks' => [['item' => 'create:shaft', 'gate_mode' => 'machine', 'recipes_to_ban' => [self::WATER_WHEEL, 'create:crafting/kinetics/shaft'], 'recipe' => null]],
        ];
        $this->import(self::document([self::wrapper()], [self::WATER_WHEEL], [$other]))->assertOk();

        $files = $this->packFiles();

        $this->assertSame('arffornia:staged', $files[self::WATER_WHEEL_PATH]['type']);
    }

    public function test_renaming_the_milestone_key_changes_the_gate(): void
    {
        $this->import(self::document([self::wrapper()]))->assertOk();
        Milestone::where('key', 'tutorial/first_power')->update(['key' => 'tutorial/power_on']);

        $files = $this->packFiles();

        $this->assertSame('arffornia:milestone/tutorial/power_on', $files[self::WATER_WHEEL_PATH]['gate']);
    }

    public function test_title_follows_the_milestone_title(): void
    {
        $this->import(self::document([self::wrapper()]))->assertOk();
        Milestone::where('key', 'tutorial/first_power')->update(['name' => 'Water power', 'name_fr' => null]);

        $files = $this->packFiles();

        $this->assertSame(['en' => 'Water power'], $files[self::WATER_WHEEL_PATH]['title']);
    }

    public static function invalidWrappers(): array
    {
        $nested = self::innerRecipe();
        $nested['type'] = 'arffornia:staged';

        return [
            'body is not a staged recipe' => [['id' => self::WATER_WHEEL, 'body' => self::innerRecipe()]],
            'gate of another milestone' => [self::wrapper(['gate' => 'arffornia:milestone/tutorial/other'])],
            'id is not a resource id' => [['id' => 'Create:Water Wheel', 'body' => self::wrapper()['body']]],
            'id climbs out of the namespace' => [['id' => 'create:../water_wheel', 'body' => self::wrapper()['body']]],
            'nested staged recipe' => [self::wrapper(['recipe' => $nested])],
            'inner recipe without a type' => [self::wrapper(['recipe' => ['pattern' => ['P']]])],
            'inner recipe is not a crafting recipe' => [self::wrapper(['recipe' => ['type' => 'minecraft:smelting', 'ingredient' => ['item' => 'create:shaft'], 'result' => ['id' => 'create:water_wheel']]])],
        ];
    }

    #[DataProvider('invalidWrappers')]
    public function test_invalid_wrapper_is_rejected_at_import(array $wrapper): void
    {
        $this->import(self::document([$wrapper]))->assertUnprocessable();

        $this->assertSame(0, StagedRecipe::count());
    }

    public function test_locked_recipes_on_an_unlock_not_in_crafting_mode_are_rejected_at_import(): void
    {
        $document = self::document([self::wrapper()]);
        $document['milestones'][0]['unlocks'][0]['gate_mode'] = 'machine';

        $this->import($document)->assertUnprocessable();
    }

    public function test_the_same_id_wrapped_twice_is_rejected_at_import(): void
    {
        $this->import(self::document([self::wrapper(), self::wrapper()]))->assertUnprocessable();

        $this->assertSame(0, StagedRecipe::count());
    }

    public function test_draft_export_round_trips_the_wrappers(): void
    {
        $document = self::document([self::wrapper()]);
        $this->import($document)->assertOk();

        $exported = $this->asService('admin')->getJson('/api/progression/drafts/current')->assertOk()->json('document');

        $this->assertSame([self::wrapper()], $exported['milestones'][0]['unlocks'][0]['recipes']);
    }

    public function test_reimport_replaces_the_stored_wrappers(): void
    {
        $this->import(self::document([self::wrapper()]))->assertOk();
        $changed = self::wrapper(['recipe' => ['type' => 'minecraft:crafting_shapeless', 'ingredients' => [['item' => 'create:shaft']], 'result' => ['count' => 1, 'id' => 'create:water_wheel']]]);

        $this->import(self::document([$changed]))->assertOk();

        $this->assertSame('minecraft:crafting_shapeless', $this->packFiles()[self::WATER_WHEEL_PATH]['recipe']['type']);
    }

    public function test_diff_reports_a_changed_wrapper(): void
    {
        $before = self::document([self::wrapper()]);
        $after = self::document([self::wrapper(['recipe' => ['type' => 'minecraft:crafting_shapeless', 'ingredients' => [], 'result' => ['id' => 'create:water_wheel']]])]);

        $diff = (new ModelDiff)->between($before, $after);

        $this->assertSame([['milestone' => 'tutorial/first_power', 'item' => 'create:water_wheel', 'fields' => ['recipes']]], $diff['unlocks']['changed']);
    }

    public function test_unusable_stored_wrapper_is_skipped(): void
    {
        $this->import(self::document([self::wrapper()]))->assertOk();
        StagedRecipe::query()->update(['body' => json_encode(['type' => 'arffornia:staged', 'gate' => self::GATE, 'recipe' => ['type' => 'arffornia:staged']])]);

        $files = $this->packFiles();

        $this->assertArrayNotHasKey(self::WATER_WHEEL_PATH, $files);
    }

    public static function retiredMachines(): array
    {
        return ['no machine' => [null], 'the Crafter' => ['arffornia:crafter']];
    }

    #[DataProvider('retiredMachines')]
    public function test_machine_unlock_for_the_retired_crafter_produces_no_recipe(?string $machine): void
    {
        $unlock = MilestoneUnlock::factory()->create(['milestone_id' => $this->milestone(['key' => 'tutorial/old'])->id, 'recipes_to_ban' => []]);
        Recipe::factory()->create(['type' => 'arffornia:old_crafter_recipe', 'machine' => $machine, 'milestone_unlock_id' => $unlock->id]);

        $files = $this->packFiles();

        $this->assertArrayNotHasKey('data/arffornia/recipe/old_crafter_recipe.json', $files);
    }

    public function test_bans_of_an_unlock_whose_replacement_was_a_crafter_recipe_are_not_written(): void
    {
        $crafterUnlock = MilestoneUnlock::factory()->create(['milestone_id' => $this->milestone(['key' => 'tutorial/old'])->id, 'recipes_to_ban' => ['create:crafting/kinetics/shaft']]);
        Recipe::factory()->create(['machine' => null, 'milestone_unlock_id' => $crafterUnlock->id]);
        $machineUnlock = MilestoneUnlock::factory()->create(['milestone_id' => $this->milestone(['key' => 'tutorial/alloys'])->id, 'recipes_to_ban' => ['mekanism:bronze']]);
        Recipe::factory()->create(['machine' => 'arffornia:alloy_furnace', 'milestone_unlock_id' => $machineUnlock->id]);

        $files = $this->packFiles();

        $this->assertSame([false, true], [isset($files['data/create/recipe/crafting/kinetics/shaft.json']), isset($files['data/mekanism/recipe/bronze.json'])]);
    }

    public function test_empty_objects_and_numeric_keys_of_the_original_recipe_are_written_verbatim(): void
    {
        $raw = '{"document":'.json_encode(self::document([self::wrapper()]), JSON_UNESCAPED_UNICODE).'}';
        $inner = '{"type":"minecraft:crafting_shaped","key":{"0":{"item":"create:shaft"}},"pattern":["0"],"result":{"id":"create:water_wheel","components":{"minecraft:enchantments":{"levels":{}}}}}';
        $raw = str_replace(json_encode(self::innerRecipe()), $inner, $raw);
        $server = $this->transformHeadersToServerVars($this->asService('admin')->defaultHeaders + ['Content-Type' => 'application/json', 'Accept' => 'application/json']);
        $this->call('PUT', '/api/progression/drafts/current', [], [], [], $server, $raw)->assertOk();

        $written = json_encode(app(RecipeDatapackService::class)->files()[self::WATER_WHEEL_PATH]['recipe']);

        $this->assertSame($inner, $written);
    }

    public function test_moving_an_unlock_in_game_keeps_its_locked_recipes(): void
    {
        $this->import(self::document([self::wrapper()]))->assertOk();
        $target = $this->milestone(['key' => 'tutorial/power_on', 'stage_id' => Milestone::first()->stage_id]);

        $this->asService('progression_editor')->postJson('/api/milestone-items/move', [
            'from_milestone_id' => Milestone::where('key', 'tutorial/first_power')->value('id'), 'to_milestone_id' => $target->id, 'item_id' => 'create:water_wheel',
        ])->assertOk();

        $this->assertSame('arffornia:milestone/tutorial/power_on', $this->packFiles()[self::WATER_WHEEL_PATH]['gate']);
    }

    private function openEditorDraft(): array
    {
        return $this->actingAs($this->admin(), 'sanctum')->postJson('/api/progression/drafts')->assertSuccessful()->json();
    }

    private function editorAct(array $draft, array $payload): TestResponse
    {
        return $this->postJson("/api/progression/drafts/{$draft['id']}/actions", ['revision' => $draft['revision'], 'action' => 'unlock.upsert', 'payload' => $payload]);
    }

    public function test_editing_a_crafting_unlock_in_the_editor_keeps_its_locked_recipes(): void
    {
        $this->import(self::document([self::wrapper()]))->assertOk();
        $draft = $this->openEditorDraft();

        $after = $this->editorAct($draft, ['key' => 'tutorial/first_power', 'item' => 'create:water_wheel', 'original_item' => 'create:water_wheel', 'gate_mode' => 'crafting'])->assertOk()->json();

        $this->assertSame([self::wrapper()], $after['document']['milestones'][0]['unlocks'][0]['recipes']);
    }

    public function test_switching_an_unlock_out_of_crafting_mode_in_the_editor_drops_its_locked_recipes(): void
    {
        $this->import(self::document([self::wrapper()]))->assertOk();
        $draft = $this->openEditorDraft();

        $after = $this->editorAct($draft, ['key' => 'tutorial/first_power', 'item' => 'create:water_wheel', 'original_item' => 'create:water_wheel', 'gate_mode' => 'machine', 'recipes_to_ban' => [self::WATER_WHEEL]])->assertOk()->json();

        $this->assertArrayNotHasKey('recipes', $after['document']['milestones'][0]['unlocks'][0]);
    }

    public function test_the_editor_refuses_to_swap_the_item_of_a_locked_unlock(): void
    {
        $this->import(self::document([self::wrapper()]))->assertOk();
        $draft = $this->openEditorDraft();

        $this->editorAct($draft, ['key' => 'tutorial/first_power', 'item' => 'create:shaft', 'original_item' => 'create:water_wheel', 'gate_mode' => 'crafting'])->assertStatus(422);
    }

    public function test_a_wrapped_mod_crafting_serializer_is_accepted_at_import(): void
    {
        $this->import(self::document([self::wrapper(['recipe' => ['type' => 'kubejs:shapeless', 'ingredients' => [['item' => 'create:shaft']], 'result' => ['id' => 'create:water_wheel']]])]))->assertOk();

        $this->assertSame('kubejs:shapeless', $this->packFiles()[self::WATER_WHEEL_PATH]['recipe']['type']);
    }

    public static function refusedMachines(): array
    {
        return ['no machine' => [null], 'the Crafter' => ['arffornia:crafter']];
    }

    #[DataProvider('refusedMachines')]
    public function test_the_editor_refuses_a_recipe_for_no_machine_or_the_crafter(?string $machine): void
    {
        $this->import(self::document([]))->assertOk();
        $draft = $this->openEditorDraft();

        $this->editorAct($draft, [
            'key' => 'tutorial/first_power', 'item' => 'create:water_wheel', 'gate_mode' => 'machine',
            'recipe' => ['machine' => $machine, 'ingredients' => [['item' => 'create:shaft']], 'result' => [['item' => 'create:water_wheel']]],
        ])->assertUnprocessable();
    }

    public function test_etag_changes_when_a_locked_recipe_or_its_milestone_title_changes(): void
    {
        $this->import(self::document([self::wrapper()]))->assertOk();
        $initial = $this->get('/api/progression/datapack')->headers->get('ETag');

        $this->travel(2)->seconds();
        StagedRecipe::first()->update(['body' => self::wrapper(['recipe' => ['type' => 'minecraft:crafting_shapeless', 'ingredients' => [], 'result' => ['id' => 'create:water_wheel']]])['body']]);
        $afterBody = $this->get('/api/progression/datapack')->headers->get('ETag');
        Milestone::where('key', 'tutorial/first_power')->update(['name' => 'Water power']);
        $afterTitle = $this->get('/api/progression/datapack')->headers->get('ETag');

        $this->assertSame(3, count(array_unique([$initial, $afterBody, $afterTitle])));
    }
}
