<?php

namespace Tests\Feature;

use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StagesRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create(['number' => 1]);
    }

    public function test_stages_page_redirects_to_progression(): void
    {

        $response = $this->get('/stages');

        $response->assertStatus(302)->assertRedirect(route('progression'));
    }

    public function test_player_stages_page_redirects_to_the_player_progression(): void
    {
        $player = User::factory()->create(['name' => 'Redirected']);

        $response = $this->get("/stages/{$player->uuid}");

        $response->assertStatus(302)->assertRedirect(route('progression.player', ['playerName' => 'Redirected']));
    }

    public function test_player_stages_redirect_is_404_for_an_unknown_player(): void
    {

        $response = $this->get('/stages/00000000000000000000000000000000');

        $response->assertNotFound();
    }

    public function test_navbar_has_no_stages_entry(): void
    {

        $response = $this->get('/');

        $response->assertOk()->assertDontSee('href="/stages"', false)->assertSee('href="'.route('progression').'"', false);
    }
}
