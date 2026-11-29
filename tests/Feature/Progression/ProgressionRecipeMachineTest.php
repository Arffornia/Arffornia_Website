<?php

namespace Tests\Feature\Progression;

use App\Models\MilestoneUnlock;
use App\Models\Recipe;

class ProgressionRecipeMachineTest extends ProgressionTestCase
{
    private function recipeOf(?string $machine = null): Recipe
    {
        $unlock = MilestoneUnlock::factory()->create(['milestone_id' => $this->milestone(['name' => 'Alloys'])->id, 'item_id' => 'mekanism:ingot_bronze', 'recipes_to_ban' => []]);

        return Recipe::factory()->create(['milestone_unlock_id' => $unlock->id, 'machine' => $machine]);
    }

    public function test_export_carries_the_recipe_machine(): void
    {
        $this->recipeOf('arffornia:alloy_furnace');

        $this->publish()->assertCreated();

        $this->getJson('/api/progression/model')->assertOk()->assertJsonPath('milestones.0.unlocks.0.recipe.machine', 'arffornia:alloy_furnace');
    }

    public function test_export_leaves_the_machine_out_when_it_is_null(): void
    {
        $this->recipeOf(null);

        $this->publish()->assertCreated();

        $this->getJson('/api/progression/model')->assertOk()->assertJsonMissingPath('milestones.0.unlocks.0.recipe.machine');
    }

    public function test_importing_a_draft_keeps_the_recipe_machine(): void
    {
        $recipe = $this->recipeOf('arffornia:alloy_furnace');
        $document = $this->asService('admin')->getJson('/api/progression/drafts/current')->assertOk()->json('document');
        $recipe->update(['machine' => null]);

        $this->asService('admin')->putJson('/api/progression/drafts/current', ['document' => $document])->assertOk();

        $this->assertSame('arffornia:alloy_furnace', Recipe::whereKey($recipe->id)->value('machine'));
    }
}
