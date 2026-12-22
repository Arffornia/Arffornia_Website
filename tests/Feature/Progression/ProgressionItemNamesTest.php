<?php

namespace Tests\Feature\Progression;

/** The progression graph names items as the game does, in the page's language. */
class ProgressionItemNamesTest extends ProgressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->stage(1, 0.8, [
            ['item' => 'arffornia:drive_core', 'count' => 500],
            ['item' => 'arffornia:tarred_plank', 'count' => 10],
            ['item' => 'oritech:atomic_forge_block', 'count' => 1],
            ['item' => 'somemod:unknown_thing', 'count' => 1],
        ]);
        $milestone = $this->milestone(['name' => 'a']);
        $milestone->unlocks()->create(['item_id' => 'arffornia:assembler', 'recipes_to_ban' => []]);
        $milestone->requirements()->create(['item_id' => 'minecraft:iron_ingot', 'amount' => 64]);
        $this->publish()->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
    }

    public function test_french_names_are_those_of_the_game(): void
    {
        $this->getJson('/api/progression/item-names?locale=fr')
            ->assertOk()
            ->assertJsonPath('arffornia:drive_core', "Noyau d'entraînement")
            ->assertJsonPath('arffornia:tarred_plank', 'Planche goudronnée');
    }

    public function test_the_items_a_milestone_takes_and_unlocks_are_named(): void
    {
        $this->getJson('/api/progression/item-names?locale=fr')
            ->assertOk()
            ->assertJsonPath('minecraft:iron_ingot', 'Lingot de fer')
            ->assertJsonPath('arffornia:assembler', 'Assembleuse');
    }

    public function test_a_name_written_in_coloured_parts_is_read_as_plain_text(): void
    {
        $this->getJson('/api/progression/item-names?locale=fr')->assertOk()->assertJsonPath('oritech:atomic_forge_block', 'Forge atomique');
    }

    public function test_an_item_no_lang_file_names_is_left_out_so_the_graph_reads_its_id(): void
    {
        $this->getJson('/api/progression/item-names?locale=fr')->assertOk()->assertJsonMissingPath('somemod:unknown_thing');
    }

    public function test_a_language_the_site_does_not_have_is_refused(): void
    {
        $this->getJson('/api/progression/item-names?locale=de')->assertUnprocessable();
    }

    public function test_the_viewer_pages_read_the_names_in_their_language(): void
    {
        $this->get('/embed/progression?locale=fr')->assertOk()->assertSee('progression\\/item-names?locale=fr', false);
        $this->get('/progression?locale=fr')->assertOk()->assertSee('progression\\/item-names?locale=fr', false);
    }
}
