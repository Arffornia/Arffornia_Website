<?php

namespace Tests\Feature;

use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_who_opens_their_profile_is_asked_to_sign_in(): void
    {
        $this->get('/profile')->assertRedirect(route('login'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
    }

    public function test_an_unknown_player_is_not_found_even_when_signed_in(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/profile/NobodyHere')->assertNotFound();
    }

    public function test_a_signed_in_player_sees_their_own_page(): void
    {
        $user = User::factory()->create(['name' => 'Friend']);

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Friend');
    }
}
