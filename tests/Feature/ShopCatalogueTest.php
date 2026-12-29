<?php

namespace Tests\Feature;

use App\Models\PendingReward;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
use App\Models\UserSale;
use App\Rewards\RewardCatalog;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\E2ESeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopCatalogueTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array<string, mixed>> */
    private static function catalogue(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/shop/catalogue.json'), true)['items'];
    }

    public function test_the_command_creates_every_item_once(): void
    {
        $this->artisan('shop:seed-catalogue')->assertSuccessful();
        $this->artisan('shop:seed-catalogue')->assertSuccessful();

        $this->assertSame(array_column(self::catalogue(), 'slug'), ShopItem::latest()->pluck('slug')->all());
    }

    public function test_a_rerun_keeps_the_texts_and_the_price_an_admin_changed(): void
    {
        $this->artisan('shop:seed-catalogue');
        ShopItem::where('slug', 'team-bell')->update(['name' => 'Big bell', 'description_fr' => 'Ding', 'real_price' => 5]);

        $this->artisan('shop:seed-catalogue');

        $bell = ShopItem::where('slug', 'team-bell')->sole();
        $this->assertSame(['Big bell', 'Ding', 5], [$bell->name, $bell->description_fr, $bell->real_price]);
    }

    public function test_production_is_refused_without_the_explicit_option(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('shop:seed-catalogue')->assertFailed();

        $this->assertSame(0, ShopItem::count());
    }

    /** @return array<string, array{string}> */
    public static function packs(): array
    {
        return ['staging' => ['demo-launcher'], 'full' => ['launcher']];
    }

    #[DataProvider('packs')]
    public function test_the_shop_page_shows_every_item_of_the_catalogue(string $pack): void
    {
        config(['site.pack' => $pack]);
        $this->artisan('shop:seed-catalogue');

        $page = $this->withHeader('Accept-Language', 'en')->get('/shop')->assertOk();

        $page->assertSeeInOrder(array_column(self::catalogue(), 'name'));
    }

    public function test_every_item_is_known_and_named_in_both_languages(): void
    {
        $names = array_map(fn (string $locale) => json_decode((string) file_get_contents(resource_path("item-names/{$locale}.json")), true), ['en' => 'en', 'fr' => 'fr']);

        foreach (self::catalogue() as $entry) {
            foreach (RewardCatalog::validate($entry['contents']) as $content) {
                $this->assertSame('item', $content['type'], $entry['slug']);
                $this->assertArrayHasKey($content['item'], $names['en']);
                $this->assertArrayHasKey($content['item'], $names['fr']);
            }
            $this->assertNotSame($entry['name'], $entry['name_fr']);
            $this->assertNotSame($entry['description'], $entry['description_fr']);
        }
    }

    public function test_no_item_is_a_part_of_the_progression(): void
    {
        $progression = (string) file_get_contents(resource_path('content-facts/progression.json'));

        foreach (self::catalogue() as $entry) {
            foreach ($entry['contents'] as $content) {
                $this->assertStringNotContainsString(json_encode($content['item'], JSON_UNESCAPED_SLASHES), $progression);
            }
        }
    }

    public function test_a_bought_item_waits_for_the_player_in_game(): void
    {
        Stage::factory()->create();
        $this->artisan('shop:seed-catalogue');
        $buyer = User::factory()->create(['money' => 1000]);
        $discs = ShopItem::where('slug', 'site-music')->sole();

        $this->actingAs($buyer, 'sanctum')->postJson("/shop/buy/{$discs->id}")->assertOk();

        $this->assertSame(500, $buyer->fresh()->money);
        $this->assertSame(['minecraft:music_disc_cat', 'minecraft:music_disc_blocks'], array_column(PendingReward::sole()->contents, 'item'));
    }

    public function test_the_default_seed_sells_no_progression_kit(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->markTestSkipped('DatabaseSeeder writes ids from 1, and the sequences of the shared test database are past that.');
        }

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, ShopItem::where('name', 'like', '%Kit')->count());
    }

    /** @return array<string, array{string, string}> */
    public static function earnedByPlaying(): array
    {
        return [
            'en' => ['en', 'You earn Arffs by playing, mostly with the quests of your Path. They cannot be bought.'],
            'fr' => ['fr', 'Les Arffs se gagnent en jouant, surtout avec les quêtes de ta Voie. Ils ne s’achètent pas.'],
        ];
    }

    #[DataProvider('earnedByPlaying')]
    public function test_the_shop_page_says_arffs_are_earned_and_cannot_be_bought(string $locale, string $sentence): void
    {
        $this->withHeader('Accept-Language', $locale)->get('/shop')->assertOk()->assertSee($sentence);
    }

    public function test_the_shop_page_does_not_say_so_where_payments_are_on(): void
    {
        config(['payments.enabled' => true]);

        $this->get('/shop')->assertOk()->assertDontSee('data-shop-earn', false);
    }

    public function test_best_sellers_appear_only_after_a_sale(): void
    {
        $this->artisan('shop:seed-catalogue');

        $this->withHeader('Accept-Language', 'en')->get('/shop')->assertOk()->assertDontSee('Best sellers');

        Stage::factory()->create();
        UserSale::create(['user_id' => User::factory()->create()->id, 'shop_item_id' => ShopItem::firstOrFail()->id]);

        $this->withHeader('Accept-Language', 'en')->get('/shop')->assertOk()->assertSee('Best sellers');
    }

    public function test_the_e2e_seed_and_the_catalogue_live_in_one_database(): void
    {
        $this->artisan('shop:seed-catalogue')->assertSuccessful();

        $this->seed(E2ESeeder::class);

        $this->assertSame(count(self::catalogue()) + 1, ShopItem::count());
    }
}
