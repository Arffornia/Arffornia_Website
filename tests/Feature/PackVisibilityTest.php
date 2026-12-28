<?php

namespace Tests\Feature;

use App\Achievements\AchievementCatalogue;
use App\Achievements\BadgeService;
use App\Content\PackVisibility;
use App\Cosmetics\Wardrobe;
use App\Models\ServiceAccount;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** A player of the small pack never sees what that pack makes impossible, on the site nor through the API. */
class PackVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const IMPOSSIBLE = ['arffornia:halfway_there', 'arffornia:atom_smasher', 'arffornia:civic_duty', 'arffornia:voice_of_the_people'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['site.pack' => 'demo-launcher', 'site.private_beta' => true, 'payments.enabled' => false]);
        Stage::factory()->create();
        $this->artisan('achievements:seed-catalogue')->assertSuccessful();
    }

    public function test_the_catalogue_page_and_a_new_wall_leave_out_what_nobody_can_win(): void
    {
        $badges = app(BadgeService::class);

        $shown = [...$this->ids($badges->catalogue('en')), ...$this->ids($badges->wall(User::factory()->create(), null, 'en')['categories'])];

        $this->assertSame([], array_intersect(self::IMPOSSIBLE, $shown));
        $this->assertContains('arffornia:core_business', $shown);
    }

    public function test_the_page_of_an_impossible_badge_is_not_found_until_a_player_holds_it(): void
    {
        $this->get('/badges/arffornia:atom_smasher')->assertNotFound();

        $this->give(User::factory()->create(), 'arffornia:atom_smasher');

        $this->get('/badges/arffornia:atom_smasher')->assertOk();
    }

    public function test_a_badge_already_won_stays_on_the_wall_of_its_holder(): void
    {
        $holder = User::factory()->create();
        $this->give($holder, 'arffornia:halfway_there');

        $wall = app(BadgeService::class)->wall($holder, null, 'en');

        $this->assertContains('arffornia:halfway_there', $this->ids($wall['categories']));
    }

    public function test_a_series_stops_at_the_last_level_the_pack_allows(): void
    {
        $holder = User::factory()->create();
        $this->give($holder, 'arffornia:goal_getter');

        $card = $this->card($holder, 'arffornia:goal_getter');

        $this->assertSame([1, null, null], [$card['levels'], $card['next_level'], $card['progress']]);
    }

    public function test_a_level_already_won_beyond_the_pack_stays(): void
    {
        $holder = User::factory()->create();
        $this->give($holder, 'arffornia:goal_getter');
        $this->give($holder, 'arffornia:goal_getter', 2);

        $card = $this->card($holder, 'arffornia:goal_getter');

        $this->assertSame([2, 2, null], [$card['level'], $card['levels'], $card['next_level']]);
    }

    public function test_the_game_gets_an_impossible_achievement_only_as_retired_once_someone_won_it(): void
    {
        $before = $this->served();
        $this->give(User::factory()->create(), 'arffornia:halfway_there');

        $this->assertArrayNotHasKey('arffornia:halfway_there', $before);
        $this->assertSame('retired', $this->served()['arffornia:halfway_there']['status']);
        $this->assertCount(1, $before['arffornia:goal_getter']['levels']);
    }

    public function test_the_game_reads_the_achievements_again_after_a_change_of_pack(): void
    {
        $version = app(AchievementCatalogue::class)->servedVersion();

        config(['site.pack' => 'launcher']);

        $this->asGame()->getJson("/api/achievements/catalogue?since={$version}")->assertJsonPath('unchanged', false);
    }

    public function test_vote_badges_come_back_with_the_votes(): void
    {
        config(['site.private_beta' => false]);

        $this->assertArrayHasKey('arffornia:civic_duty', $this->served());
    }

    public function test_the_game_gets_no_quest_of_a_missing_mod_or_a_later_stage(): void
    {
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        $this->artisan('paths:seed-quests')->assertSuccessful();

        $keys = array_column($this->asGame()->getJson('/api/paths/quests')->assertOk()->json('quests'), 'key');

        $this->assertSame([], array_intersect(['arffornia:frontier/naga', 'arffornia:workshop/deep_miner'], $keys));
        $this->assertContains('arffornia:workshop/alloy_run', $keys);
    }

    public function test_a_cosmetic_nobody_can_get_is_listed_only_once_owned(): void
    {
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        $before = array_column($this->getJson('/api/cosmetics')->json('cosmetics'), 'key');
        app(Wardrobe::class)->grant(User::factory()->create(), 'arffornia:pet/orbital_jelly', 'admin');

        $after = array_column($this->getJson('/api/cosmetics')->json('cosmetics'), 'key');

        $this->assertSame([], array_intersect(['arffornia:pet/orbital_jelly', 'arffornia:title/supporter'], $before));
        $this->assertSame(['arffornia:pet/orbital_jelly'], array_values(array_diff($after, $before)));
    }

    public function test_a_shop_item_of_a_missing_mod_is_neither_shown_nor_sold(): void
    {
        $motors = ShopItem::factory()->create(['contents' => [['type' => 'item', 'item' => 'oritech:motor', 'count' => 4]]]);
        $gears = ShopItem::factory()->create(['contents' => [['type' => 'item', 'item' => 'create:cogwheel', 'count' => 4]]]);
        $buyer = User::factory()->create(['money' => 100000]);

        $this->assertSame([$gears->id], array_column($this->getJson('/api/shop/newest/5')->json(), 'id'));
        $this->getJson("/api/shop/item/{$motors->id}")->assertNotFound();
        $this->get("/shop/{$motors->id}")->assertNotFound();
        $this->actingAs($buyer)->postJson("/shop/buy/{$motors->id}")->assertJsonPath('success', false);
    }

    public function test_the_guide_leaves_out_idle_machines_and_the_recipes_of_missing_mods(): void
    {
        $this->get('/wiki/multiblocks/particle_injector')->assertNotFound();
        $this->get('/wiki/multiblocks/smelter')->assertOk();
        foreach (['en', 'fr'] as $locale) {
            $this->withUnencryptedCookie('locale', $locale)->get('/wiki/components/stage-2')->assertOk()
                ->assertDontSee('Oritech')->assertDontSee('Industrial Foregoing')->assertSee('1812');
        }

        foreach (['en', 'fr'] as $locale) {
            $this->withUnencryptedCookie('locale', $locale)->get('/wiki/components/stage-3')->assertOk()->assertDontSee('PneumaticCraft');
        }
        $this->get('/wiki/multiblocks/smelter')->assertSee('Avec Create,');

        config(['site.pack' => 'launcher']);

        $this->get('/wiki/components/stage-2')->assertSee('Oritech');
    }

    /** A mod the filter does not know would show its recipe on every pack. */
    public function test_every_mod_that_starts_a_sentence_of_the_guide_is_known_to_the_filter(): void
    {
        $named = [];
        foreach (File::allFiles(resource_path('wiki/guide')) as $page) {
            preg_match_all('/(?:^|\.\s+)(?:With|Avec) (\p{Lu}[^,.\n]*),/mu', $page->getContents(), $found);
            $named = [...$named, ...array_merge(...array_map(fn (string $names) => preg_split('/ (?:and|et) /', $names), $found[1]))];
        }

        $this->assertContains('PneumaticCraft', $named);
        $this->assertSame([], array_values(array_diff($named, array_keys(PackVisibility::MODS_NAMED_IN_GUIDE))));
    }

    private function give(User $user, string $id, int $level = 1): void
    {
        UserAchievement::factory()->create(['user_id' => $user->id, 'achievement_id' => $id, 'level' => $level]);
    }

    /** @return array<string, mixed> */
    private function card(User $user, string $id): array
    {
        return collect(app(BadgeService::class)->wall($user, null, 'en')['categories'])->flatten(1)->firstWhere('id', $id);
    }

    /** @return array<string, array<string, mixed>> the catalogue of the game server, by id */
    private function served(): array
    {
        return array_column($this->asGame()->getJson('/api/achievements/catalogue')->assertOk()->json('achievements'), null, 'id');
    }

    private function asGame(): static
    {
        $account = ServiceAccount::factory()->create(['roles' => 'progression_editor,reward_service']);

        return $this->withToken($account->createToken('test')->plainTextToken);
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $categories
     * @return list<string>
     */
    private function ids(array $categories): array
    {
        return array_column(array_merge(...array_values($categories)), 'id');
    }
}
