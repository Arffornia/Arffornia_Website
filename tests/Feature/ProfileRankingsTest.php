<?php

namespace Tests\Feature;

use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileRankingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
    }

    public function test_a_player_can_leave_the_rankings(): void
    {
        // Arrange
        $player = User::factory()->create(['name' => 'Shy', 'progress_point' => 50]);

        // Act
        $response = $this->actingAs($player)->putJson('/profile/rankings', ['public' => false]);

        // Assert
        $response->assertOk()->assertExactJson(['public' => false]);
        $this->get('/')->assertDontSee('data-podium-name>Shy<', false);
    }

    public function test_the_switch_reaches_the_rankings_without_waiting_for_the_cache(): void
    {
        // Arrange
        $player = User::factory()->create(['name' => 'Back', 'progress_point' => 50, 'show_in_rankings' => false]);
        $this->get('/');

        // Act
        $this->actingAs($player)->putJson('/profile/rankings', ['public' => true])->assertOk();

        // Assert
        $this->get('/')->assertSee('data-podium-name>Back<', false);
    }

    public function test_guests_cannot_change_it(): void
    {
        $this->putJson('/profile/rankings', ['public' => false])->assertUnauthorized();
    }

    public function test_only_the_owner_sees_the_switch_on_a_profile(): void
    {
        // Arrange
        $owner = User::factory()->create(['name' => 'Owner']);
        $visitor = User::factory()->create(['name' => 'Visitor']);

        // Act
        $own = $this->actingAs($owner)->get('/profile/Owner');
        $other = $this->actingAs($visitor)->get('/profile/Owner');

        // Assert
        $own->assertSee('data-rankings-switch', false);
        $other->assertDontSee('data-rankings-switch', false);
    }

    public function test_the_api_profile_does_not_expose_the_setting(): void
    {
        $player = User::factory()->create();

        $this->assertArrayNotHasKey('show_in_rankings', $player->fresh()->toArray());
    }
}
