<?php

namespace Tests\Feature\Api;

use App\Cosmetics\Wardrobe;
use App\Models\Cosmetic;
use App\Models\ServiceAccount;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * How the game server learns what a player wears: Arffornia_Mods `HttpOutfitSource` and `Outfit.parse` (Mods#402).
 * The mod reads `equipped.hat` and `equipped.pet`, ignores every other field, and leaves out a key it has no model for.
 * An answer without an `equipped` object is "no answer" to it: the outfit in game does not change.
 */
class OutfitContractTest extends ApiTestCase
{
    /** `Outfit.MODELLED` of the mod: the cosmetics it draws. Change it with the mod. */
    private const DRAWN_BY_THE_MOD = ['arffornia:hat/hard_hat', 'arffornia:pet/robot_fox'];

    /** The `equipped` of the mod's `OutfitTest#readsTheHatAndThePetFromTheWebsite`, to the byte. */
    private const EQUIPPED_IN_THE_MOD_TEST = '"equipped":{"hat":"arffornia:hat\/hard_hat","pet":"arffornia:pet\/robot_fox","title":"arffornia:title\/scout"}';

    private User $wearer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        $this->wearer = $this->player(['uuid' => '0123abcd00004000800000000000beef']);
    }

    private function wear(string ...$keys): void
    {
        foreach ($keys as $key) {
            app(Wardrobe::class)->grant($this->wearer, $key, 'admin');
            app(Wardrobe::class)->equip($this->wearer, Cosmetic::findOrFail($key)->slot, $key);
        }
    }

    public function test_the_game_server_logs_in_and_reads_the_json_the_mod_parses(): void
    {
        $this->travelTo('2026-12-29 16:19:30');
        $this->wear('arffornia:hat/hard_hat', 'arffornia:pet/robot_fox', 'arffornia:title/scout');
        ServiceAccount::create(['name' => 'minecraft', 'client_id' => $id = (string) Str::uuid(), 'client_secret' => Hash::make('good-secret'),
            'roles' => 'progression_editor,user_editor,team_editor,reward_service']);
        $token = $this->postJson('/api/auth/token/svc', ['client_id' => $id, 'client_secret' => 'good-secret'])->json('token');
        $this->app['auth']->forgetGuards();

        $response = $this->withToken($token)->getJson('/api/players/0123abcd00004000800000000000beef/cosmetics');

        $granted = '"source":"admin","granted_at":"2026-12-29T16:19:30+00:00"}';
        $response->assertOk()->assertContent('{"owned":[{"key":"arffornia:hat\/hard_hat",'.$granted.',{"key":"arffornia:pet\/robot_fox",'.$granted
            .',{"key":"arffornia:title\/scout",'.$granted.'],'.self::EQUIPPED_IN_THE_MOD_TEST.'}');
    }

    public function test_nothing_chosen_is_an_empty_object_not_a_list(): void
    {
        $response = $this->asService('reward_service')->getJson("/api/players/{$this->wearer->uuid}/cosmetics");

        $response->assertOk()->assertContent('{"owned":[],"equipped":{}}');
    }

    public function test_a_hat_taken_off_or_taken_back_is_left_out(): void
    {
        $this->wear('arffornia:hat/hard_hat', 'arffornia:pet/robot_fox');
        app(Wardrobe::class)->equip($this->wearer, 'hat', null);
        app(Wardrobe::class)->revoke($this->wearer, 'arffornia:pet/robot_fox', 'admin');

        $response = $this->asService('reward_service')->getJson("/api/players/{$this->wearer->uuid}/cosmetics");

        $this->assertStringEndsWith('"equipped":{}}', (string) $response->getContent());
    }

    public function test_a_hat_the_mod_has_no_model_for_is_still_sent_and_the_wardrobe_says_nobody_sees_it(): void
    {
        config(['shop.cosmetics_shown_in_game' => self::DRAWN_BY_THE_MOD]);
        $this->wear('arffornia:hat/straw_hat');

        $this->asService('reward_service')->getJson("/api/players/{$this->wearer->uuid}/cosmetics")
            ->assertOk()->assertExactJsonStructure(['owned' => [['key', 'source', 'granted_at']], 'equipped' => ['hat']])
            ->assertJsonPath('equipped.hat', 'arffornia:hat/straw_hat');

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->withUnencryptedCookie('locale', 'en')->actingAs($this->wearer)->get('/wardrobe')->assertOk()->assertSee('nobody sees it');
    }

    /** @return array<string, array{string|null, string, int}> */
    public static function refusals(): array
    {
        return [
            'no token' => [null, '0123abcd00004000800000000000beef', 401],
            'a game server without the role' => ['progression_editor,user_editor,team_editor', '0123abcd00004000800000000000beef', 403],
            'a player the website does not know' => ['reward_service', '00000000000000000000000000000bad', 404],
            'a uuid with dashes, which the mod removes' => ['reward_service', '0123abcd-0000-4000-8000-00000000beef', 404],
        ];
    }

    #[DataProvider('refusals')]
    public function test_a_refusal_has_no_equipped_field(?string $roles, string $uuid, int $status): void
    {
        $caller = $roles === null ? $this : $this->asService($roles);

        $caller->getJson("/api/players/{$uuid}/cosmetics")->assertStatus($status)->assertJsonMissingPath('equipped');
    }

    public function test_the_cosmetics_the_mod_draws_are_published_and_no_other_is_said_to_show_in_game(): void
    {
        $this->assertEqualsCanonicalizing(self::DRAWN_BY_THE_MOD, Cosmetic::published()->whereIn('key', self::DRAWN_BY_THE_MOD)->pluck('key')->all());
        $this->assertSame([], array_diff(config('shop.cosmetics_shown_in_game'), self::DRAWN_BY_THE_MOD));
    }
}
