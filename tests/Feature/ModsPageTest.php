<?php

namespace Tests\Feature;

use App\Mods\ModCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_tagged_mod_has_a_card_with_its_tags(): void
    {
        $catalog = app(ModCatalog::class);

        $response = $this->get('/mods');

        $response->assertOk();
        $this->assertSame(count($catalog->mods()), substr_count($response->getContent(), 'data-mod="data-mod"'));
        $response->assertSee('id="mod-create"', false)->assertSee('data-tags="tech', false);
    }

    public function test_the_page_speaks_the_visitor_language(): void
    {
        $this->withUnencryptedCookie('locale', 'fr')->get('/mods')
            ->assertSee('Engrenages, tapis et machines cinétiques')
            ->assertSee('Agriculture');
    }

    public function test_no_mod_name_mentions_a_mod_loader(): void
    {
        $others = app(ModCatalog::class)->others();

        $this->assertSame([], array_values(array_filter($others, fn (string $name) => stripos($name, 'neoforge') !== false)));
    }

    public function test_every_mod_logo_exists(): void
    {
        foreach (app(ModCatalog::class)->mods() as $mod) {
            $this->assertFileExists(public_path($mod['logo']), $mod['id']);
        }
    }
}
