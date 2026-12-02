<?php

namespace Tests\Feature\Progression;

use App\Models\Progression;
use App\Models\User;

/** The progression privacy switch on /profile/{name}: offered to the player's members and to admins only. */
class ProfilePrivacySwitchTest extends ProgressionTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->player(['name' => 'Owner']);
    }

    public function test_the_owner_sees_the_switch_on_their_profile(): void
    {
        $response = $this->actingAs($this->owner)->get('/profile/Owner');

        $response->assertOk()
            ->assertSee('data-privacy-switch', false)
            ->assertSee(url("/api/progressions/{$this->owner->active_progression_id}/visibility"), false);
    }

    public function test_the_switch_reflects_a_private_progression(): void
    {
        Progression::whereKey($this->owner->active_progression_id)->update(['is_public' => false]);

        $html = $this->actingAs($this->owner)->get('/profile/Owner')->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*data-privacy-switch(?![^>]*checked)[^>]*>/', $html);
    }

    public function test_an_admin_sees_the_switch_on_any_profile(): void
    {
        $admin = $this->player(['name' => 'Boss', 'role' => 'user,admin']);

        $response = $this->actingAs($admin)->get('/profile/Owner');

        $response->assertOk()->assertSee('data-privacy-switch', false);
    }

    public function test_another_player_does_not_see_the_switch(): void
    {
        $other = $this->player(['name' => 'Other']);

        $response = $this->actingAs($other)->get('/profile/Owner');

        $response->assertOk()->assertDontSee('data-privacy-switch', false);
    }

    public function test_a_guest_does_not_see_the_switch(): void
    {
        $response = $this->get('/profile/Owner');

        $response->assertOk()->assertDontSee('data-privacy-switch', false);
    }

    public function test_the_owner_can_save_the_switch_with_the_web_session(): void
    {
        $response = $this->actingAs($this->owner)->putJson("/api/progressions/{$this->owner->active_progression_id}/visibility", ['public' => false]);

        $response->assertOk()->assertJson(['public' => false]);
        $this->assertFalse(Progression::find($this->owner->active_progression_id)->is_public);
    }
}
