<?php

namespace Tests\Feature;

use App\Cosmetics\Wardrobe;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WardrobePageTest extends TestCase
{
    use RefreshDatabase;

    private const HAT = 'arffornia:hat/hard_hat';

    private const OTHER_HAT = 'arffornia:hat/straw_hat';

    private const TITLE = 'arffornia:title/night_owl';

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        Stage::factory()->create();
        $this->player = User::factory()->create(['role' => 'user']);
        $this->withUnencryptedCookie('locale', 'en');
    }

    private function give(User $player, string ...$keys): void
    {
        foreach ($keys as $key) {
            app(Wardrobe::class)->grant($player, $key, 'admin');
        }
    }

    /** @return array<string, string> */
    private function outfit(User $player): array
    {
        return app(Wardrobe::class)->loadout($player);
    }

    private function choose(string $slot, ?string $key): TestResponse
    {
        return $this->actingAs($this->player)->put('/wardrobe', ['slot' => $slot, 'key' => $key]);
    }

    public function test_a_player_sees_what_they_own_and_nothing_else(): void
    {
        $this->give($this->player, self::HAT);
        $this->give(User::factory()->create(), self::TITLE);

        $this->actingAs($this->player)->get('/wardrobe')->assertOk()
            ->assertSee('Station Hard Hat')->assertSee('Nothing chosen')->assertDontSee('Night Owl');
    }

    public function test_a_cosmetic_taken_back_is_no_longer_shown(): void
    {
        $this->give($this->player, self::HAT);
        app(Wardrobe::class)->revoke($this->player, self::HAT, 'admin');

        $this->actingAs($this->player)->get('/wardrobe')->assertDontSee('Station Hard Hat')->assertSee('data-wardrobe-empty', false);
    }

    public function test_choosing_an_owned_cosmetic_replaces_the_one_in_its_slot_only(): void
    {
        $this->give($this->player, self::HAT, self::OTHER_HAT, self::TITLE);

        $this->choose('title', self::TITLE);
        $this->choose('hat', self::HAT);
        $this->choose('hat', self::OTHER_HAT)->assertRedirect(route('wardrobe').'#slot-hat');

        $this->assertEquals(['hat' => self::OTHER_HAT, 'title' => self::TITLE], $this->outfit($this->player));
        $this->get('/wardrobe')->assertSee('Your choice: Straw Hat')->assertSee('Take off: Straw Hat')->assertSee('Choose: Station Hard Hat');
    }

    public function test_a_player_can_wear_nothing(): void
    {
        $this->give($this->player, self::HAT);
        $this->choose('hat', self::HAT);

        $this->choose('hat', '')->assertRedirect();

        $this->assertSame([], $this->outfit($this->player));
    }

    public function test_a_cosmetic_the_player_does_not_own_is_refused(): void
    {
        $this->give(User::factory()->create(), self::HAT);

        $this->followingRedirects()->choose('hat', self::HAT)->assertSee('You do not own this cosmetic.');

        $this->assertSame([], $this->outfit($this->player));
    }

    public function test_a_cosmetic_cannot_go_in_another_slot(): void
    {
        $this->give($this->player, self::HAT);

        $this->choose('title', self::HAT)->assertRedirect();

        $this->assertSame([], $this->outfit($this->player));
    }

    public function test_an_unknown_slot_or_a_missing_key_changes_nothing(): void
    {
        $this->give($this->player, self::HAT);
        $this->choose('hat', self::HAT);

        $this->put('/wardrobe', ['slot' => 'cape', 'key' => ''])->assertSessionHasErrors('slot');
        $this->put('/wardrobe', ['slot' => 'hat'])->assertSessionHasErrors('key');

        $this->assertSame(['hat' => self::HAT], $this->outfit($this->player));
    }

    public function test_the_outfit_changed_is_always_the_one_of_the_signed_in_player(): void
    {
        $other = User::factory()->create();
        $this->give($other, self::HAT);
        $this->give($this->player, self::HAT);
        app(Wardrobe::class)->equip($other, 'hat', self::HAT);

        $this->actingAs($this->player)->put('/wardrobe', ['slot' => 'hat', 'key' => '', 'user_id' => $other->id, 'uuid' => $other->uuid]);

        $this->assertSame(['hat' => self::HAT], $this->outfit($other));
    }

    public function test_the_api_refuses_to_change_the_outfit_of_someone_else(): void
    {
        $other = User::factory()->create(['uuid' => '853c80ef3c3749fdaa49938b674adae6']);
        $this->give($other, self::HAT);
        Sanctum::actingAs($this->player);

        $this->putJson("/api/players/{$other->uuid}/cosmetics/loadout", ['slot' => 'hat', 'key' => self::HAT])->assertForbidden();

        $this->assertSame([], $this->outfit($other));
    }

    public function test_a_visitor_is_sent_to_the_login(): void
    {
        $this->get('/wardrobe')->assertRedirect(route('login'));
        $this->put('/wardrobe', ['slot' => 'hat', 'key' => self::HAT])->assertRedirect(route('login'));
    }

    public function test_changes_are_rate_limited_per_player(): void
    {
        config(['ratelimit.wardrobe' => 2]);
        $this->choose('hat', '')->assertRedirect();
        $this->choose('hat', '')->assertRedirect();

        $this->choose('hat', '')->assertStatus(429);

        $this->actingAs(User::factory()->create(['role' => 'user']))->put('/wardrobe', ['slot' => 'hat', 'key' => ''])->assertRedirect();
    }

    public function test_the_page_says_that_the_game_does_not_show_cosmetics_yet(): void
    {
        $this->give($this->player, self::HAT);

        $this->actingAs($this->player)->get('/wardrobe')->assertSee('data-wardrobe-notice', false)->assertSee('nobody sees it');
        $this->followingRedirects()->choose('hat', self::HAT)->assertSee('It does not show in game yet.');
    }

    public function test_only_the_slots_the_game_does_not_draw_carry_the_warning_once_it_draws_one(): void
    {
        config(['shop.cosmetic_slots_shown_in_game' => ['hat']]);
        $this->give($this->player, self::HAT, self::TITLE);

        $page = $this->actingAs($this->player)->get('/wardrobe')->assertDontSee('data-wardrobe-notice', false);

        $this->assertSame(1, substr_count((string) $page->getContent(), 'Not visible in game yet'));
        $page->assertSeeInOrder(['Night Owl', 'Hat']);
        $this->followingRedirects()->choose('hat', self::HAT)->assertDontSee('It does not show in game yet.');
    }

    public function test_an_empty_wardrobe_says_how_to_earn_cosmetics_and_links_to_the_shop(): void
    {
        $this->actingAs($this->player)->get('/wardrobe')->assertOk()
            ->assertSee('You earn them by playing')->assertSee('The game does not show them yet.')->assertSee('href="'.url('/shop').'"', false);
    }

    public function test_the_warning_stays_on_team_cosmetics_and_on_an_empty_wardrobe_once_the_game_draws_one_slot(): void
    {
        config(['shop.cosmetic_slots_shown_in_game' => ['hat']]);
        $this->actingAs($this->player)->get('/wardrobe')->assertSee('The game does not show all of them yet.');

        $this->give($this->player, 'arffornia:rocket_livery/flames');

        $this->get('/wardrobe')->assertSeeInOrder(['Flame rocket', 'Not visible in game yet']);
    }

    public function test_a_team_cosmetic_is_shown_without_a_button(): void
    {
        $this->give($this->player, 'arffornia:rocket_livery/flames');

        $this->actingAs($this->player)->get('/wardrobe')->assertSee('Flame rocket')->assertDontSee('Choose: Flame rocket');
    }

    public function test_the_wardrobe_is_linked_from_the_own_profile_and_from_the_shop(): void
    {
        $link = 'href="'.route('wardrobe').'"';
        $this->get('/shop')->assertDontSee($link, false);

        $this->actingAs($this->player)->get('/shop')->assertSee($link, false);
        $this->get('/profile')->assertSee($link, false);
        $this->get('/profile/'.User::factory()->create()->name)->assertDontSee($link, false);
    }
}
