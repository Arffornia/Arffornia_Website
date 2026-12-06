<?php

namespace Tests\Feature;

use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgressionViewerPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_view_loads_the_fixture_without_a_player_state(): void
    {
        config(['progression.source' => 'fixture']);

        $response = $this->get('/progression');

        $response->assertOk();
        $response->assertSee('progression-fixture\\/model.json', false);
        $response->assertSee('"stateUrl":null', false);
    }

    public function test_player_view_loads_the_demo_state_for_a_known_player(): void
    {
        config(['progression.source' => 'fixture']);
        Stage::factory()->create(['number' => 1]);
        User::factory()->create(['name' => 'Steve']);

        $response = $this->get('/progression/Steve');

        $response->assertOk();
        $response->assertSee('progression-fixture\\/state-demo.json', false);
    }

    public function test_player_view_is_not_found_for_an_unknown_player(): void
    {
        config(['progression.source' => 'fixture']);

        $this->get('/progression/NobodyHere')->assertNotFound();
    }

    public function test_player_name_is_escaped_in_the_page(): void
    {
        config(['progression.source' => 'fixture']);
        Stage::factory()->create(['number' => 1]);
        User::factory()->create(['name' => '<b>"x']);

        $response = $this->get('/progression/'.rawurlencode('<b>"x'));

        $response->assertOk();
        $response->assertDontSee('<b>"x', false);
    }

    public function test_committed_fixture_files_exist(): void
    {
        foreach (['model.json', 'icons.json', 'state-demo.json'] as $file) {
            $this->assertFileExists(public_path("progression-fixture/{$file}"));
        }
    }

    public function test_guest_sees_a_login_call_to_action_on_the_catalog(): void
    {
        config(['progression.source' => 'fixture']);

        $response = $this->get('/progression');

        $response->assertOk();
        $notice = $response->viewData('config')['notice'];
        $this->assertSame(__('progression.login_cta'), $notice['action']['label']);
    }

    public function test_logged_in_player_does_not_see_the_login_call_to_action(): void
    {
        config(['progression.source' => 'fixture']);
        Stage::factory()->create(['number' => 1]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/progression');

        $response->assertOk();
        $this->assertArrayNotHasKey('action', $response->viewData('config')['notice'] ?? []);
    }

    public function test_nav_links_to_the_viewer(): void
    {
        $this->get('/news')->assertSee('href="'.route('progression').'"', false);
    }

    public function test_launcher_embed_hides_the_site_header_and_footer(): void
    {
        config(['progression.source' => 'fixture']);
        Stage::factory()->create(['number' => 1]);
        User::factory()->create(['name' => 'Steve']);

        $response = $this->get('/progression/Steve?embed=launcher&theme=light');

        $response->assertOk();
        $response->assertSee('data-theme="light"', false);
        $response->assertSee('class="is-embed"', false);
        $response->assertDontSee('<footer', false);
        $response->assertDontSee('<nav', false);
    }

    public function test_launcher_embed_shows_no_login_notice_and_its_own_search(): void
    {
        config(['progression.source' => 'fixture']);
        Stage::factory()->create(['number' => 1]);
        User::factory()->create(['name' => 'Steve']);

        $config = $this->get('/progression/Steve?embed=launcher')->viewData('config');

        $this->assertSame([null, true], [$config['notice'], $config['searchButton']]);
    }

    public function test_launcher_embed_defaults_to_the_dark_theme(): void
    {
        config(['progression.source' => 'fixture']);
        Stage::factory()->create(['number' => 1]);
        User::factory()->create(['name' => 'Steve']);

        $response = $this->get('/progression/Steve?embed=launcher&theme=<x>');

        $response->assertSee('data-theme="dark"', false);
    }

    public function test_page_keeps_the_site_chrome_without_the_launcher_embed(): void
    {
        config(['progression.source' => 'fixture']);

        $response = $this->get('/progression?embed=other');

        $response->assertSee('<footer', false);
        $this->assertFalse($response->viewData('config')['searchButton']);
    }
}
