<?php

namespace Tests\Feature;

use App\Models\PendingReward;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
use App\Models\UserSale;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\E2ESeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class ShopCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private function seedItems(): PendingCommand
    {
        return $this->artisan('shop:seed-catalogue', ['--path' => base_path('tests/fixtures/shop/catalogue.json')]);
    }

    public function test_the_command_creates_every_item_once(): void
    {
        $this->seedItems()->assertSuccessful();
        $this->seedItems()->assertSuccessful();

        $this->assertSame(['team-bell', 'site-music'], ShopItem::latest()->pluck('slug')->all());
    }

    public function test_a_rerun_keeps_the_texts_and_the_price_an_admin_changed(): void
    {
        $this->seedItems();
        ShopItem::where('slug', 'team-bell')->update(['name' => 'Big bell', 'description_fr' => 'Ding', 'real_price' => 5]);

        $this->seedItems();

        $bell = ShopItem::where('slug', 'team-bell')->sole();
        $this->assertSame(['Big bell', 'Ding', 5], [$bell->name, $bell->description_fr, $bell->real_price]);
    }

    public function test_the_shipped_catalogue_sells_no_item(): void
    {
        $this->artisan('shop:seed-catalogue')->assertSuccessful();

        $this->assertSame(0, ShopItem::count(), 'coins buy cosmetics only (ADR 0018)');
    }

    public function test_production_is_refused_without_the_explicit_option(): void
    {
        $this->app['env'] = 'production';

        $this->seedItems()->assertFailed();

        $this->assertSame(0, ShopItem::count());
    }

    public function test_a_bought_item_waits_for_the_player_in_game(): void
    {
        Stage::factory()->create();
        $this->seedItems();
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

    public function test_best_sellers_appear_only_after_a_sale(): void
    {
        $this->seedItems();

        $this->withHeader('Accept-Language', 'en')->get('/shop')->assertOk()->assertDontSee('Best sellers');

        Stage::factory()->create();
        UserSale::create(['user_id' => User::factory()->create()->id, 'shop_item_id' => ShopItem::firstOrFail()->id]);

        $this->withHeader('Accept-Language', 'en')->get('/shop')->assertOk()->assertSee('Best sellers');
    }

    public function test_the_e2e_seed_and_the_catalogue_live_in_one_database(): void
    {
        $this->seedItems()->assertSuccessful();

        $this->seed(E2ESeeder::class);

        $this->assertSame(3, ShopItem::count());
    }
}
