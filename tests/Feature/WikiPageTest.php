<?php

namespace Tests\Feature;

use App\Wiki\WikiRenderer;
use App\Wiki\WikiRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WikiPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_index_lists_the_sections(): void
    {
        $this->get('/wiki')
            ->assertOk()
            ->assertSee('href="'.url('/wiki/components/stage-1').'"', false)
            ->assertSee('href="'.url('/wiki/multiblocks/smelter').'"', false)
            ->assertDontSee('href="'.url('/wiki/machines/crafter').'"', false);
    }

    public function test_a_multiblock_page_shows_block_counts_and_one_grid_per_layer(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'en')->get('/wiki/multiblocks/smelter')->assertOk();

        $response->assertSee('<h1>Smelter</h1>', false)
            ->assertSee('src="'.url('/icons/128/arffornia/machine_casing.png').'"', false)
            ->assertSee('Layer 3');
        // The whole structure is one widget with a button, a grid and a bill of materials per layer, then
        // "layer by layer" draws each layer on its own.
        $html = $response->getContent();
        $this->assertSame(3, substr_count($html, 'class="wiki-scene__btn"'));
        $this->assertSame(3, substr_count($html, 'class="wiki-scene__grid"'));
        $this->assertSame(3, substr_count($html, 'class="ui-panel wiki-layer"'));
        $response->assertSeeInOrder(['data-layer="1"', 'Smelter Controller', '<b>1</b>'], false)
            ->assertSee('3 × 3 × 3')
            ->assertSeeInOrder(['id="item-recipe"', 'class="ui-panel wiki-recipe"', url('/icons/128/minecraft/blast_furnace.png'), 'href="#item-recipe"'], false)
            ->assertSeeInOrder(['On this page', 'href="#blocks-needed"', 'href="#whole-structure"', 'href="#layer-by-layer"'], false);
    }

    public function test_a_recipe_draws_the_crafting_grid(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'en')->get('/wiki/multiblocks/smelter')->assertOk();

        $response->assertSee('src="'.url('/icons/128/minecraft/bricks.png').'"', false)
            ->assertSee('class="ui-panel wiki-recipe"', false)
            ->assertSeeInOrder(['Station', 'Crafting Table', 'Shape', 'Shaped'])
            ->assertSee('class="wiki-head__lead"', false);
    }

    public function test_an_item_link_points_to_the_page_that_owns_the_item(): void
    {
        $this->withUnencryptedCookie('locale', 'en')->get('/wiki/components/stage-1')
            ->assertSee('<a class="wiki-item" href="'.url('/wiki/components/stage-1').'">', false);
    }

    public function test_the_retired_crafter_page_is_gone(): void
    {
        $this->get('/wiki/machines/crafter')->assertNotFound();
    }

    public function test_the_french_page_is_served_to_a_french_visitor(): void
    {
        $this->withUnencryptedCookie('locale', 'fr')->get('/wiki/multiblocks/smelter')
            ->assertOk()
            ->assertSee('<h1>Fonderie</h1>', false)
            ->assertSee('Couche 2');
    }

    public function test_a_french_recipe_names_vanilla_ingredients_in_french(): void
    {
        $this->withUnencryptedCookie('locale', 'fr')->get('/wiki/multiblocks/smelter')
            ->assertOk()
            ->assertSee('title="Haut fourneau"', false)
            ->assertSee('title="Briques"', false)
            ->assertDontSee('title="Blast Furnace"', false);
    }

    public function test_an_item_name_falls_back_to_english_then_to_the_id(): void
    {
        $root = sys_get_temp_dir().'/wiki-'.bin2hex(random_bytes(4));
        mkdir("$root/lang", 0777, true);
        mkdir("$root/names", 0777, true);
        file_put_contents("$root/lang/fr.json", json_encode(['item.arffornia.seed_core' => 'Noyau de graine']));
        file_put_contents("$root/names/en.json", json_encode(['minecraft:stone' => 'Stone', 'arffornia:seed_core' => 'Seed Core', 'mymod:gear' => 'Gear']));
        file_put_contents("$root/names/fr.json", json_encode(['minecraft:stone' => 'Roche']));
        $repository = new WikiRepository($root, [], "$root/names");

        $names = array_map(fn (string $id) => $repository->itemName($id, 'fr'), ['arffornia:seed_core', 'minecraft:stone', 'mymod:gear', 'mymod:copper_wire']);

        $this->assertSame(['Noyau de graine', 'Roche', 'Gear', 'Copper Wire'], $names);
    }

    public function test_an_unknown_page_is_a_404(): void
    {
        $this->get('/wiki/multiblocks/nothing')->assertNotFound();
    }

    public function test_a_path_with_dots_never_reaches_the_filesystem(): void
    {
        $this->get('/wiki/..%2F..%2F.env')->assertNotFound();
    }

    public function test_every_shipped_page_renders_with_tags_from_the_subset_only(): void
    {
        $repository = WikiRepository::fromConfig();
        $renderer = new WikiRenderer($repository, config('wiki.icon_base'));

        foreach (['en', 'fr'] as $locale) {
            foreach ($repository->pages($locale) as $page) {
                $renderer->render($page, $locale);
                $this->assertSame([], $renderer->errors, "$locale/{$page->path}");
            }
        }
    }

    public function test_a_command_link_in_a_row_reads_as_plain_text(): void
    {
        $this->get('/wiki/getting-started/tutorials')
            ->assertOk()
            ->assertSee('<strong>Start the tour</strong>: <code>/tutorial begin new_player</code>', false)
            ->assertDontSee('<pre>', false);
    }

    public function test_raw_html_and_unknown_tags_in_a_page_are_not_rendered(): void
    {
        $root = sys_get_temp_dir().'/wiki-'.bin2hex(random_bytes(4));
        mkdir("$root/guide", 0777, true);
        file_put_contents("$root/guide/index.md", "# Home\n\n<script>alert(1)</script>\n\n<Video id=\"x\" />\n");
        $repository = new WikiRepository($root, []);
        $renderer = new WikiRenderer($repository, '/icons/128');

        $html = $renderer->render($repository->page('index', 'en'), 'en');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertSame(['unsupported tag Video'], $renderer->errors);
    }
}
