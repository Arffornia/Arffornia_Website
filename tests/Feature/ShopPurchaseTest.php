<?php

namespace Tests\Feature;

use App\Models\PendingReward;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
use App\Models\UserSale;
use App\Services\ShopItemsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopPurchaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
    }

    private function makeItem(array $attributes = []): ShopItem
    {
        return ShopItem::create(array_merge([
            'name' => 'Diamond pack',
            'description' => 'Some diamonds',
            'img_url' => 'diamond.png',
            'category_id' => 1,
            'real_price' => 100,
            'promo_price' => 0,
            'is_unique' => false,
            'commands' => ['give {player} minecraft:diamond 1'],
            'contents' => [['type' => 'item', 'item' => 'minecraft:diamond', 'count' => 1]],
        ], $attributes));
    }

    private function makeUser(float $money): User
    {
        return User::factory()->create(['money' => $money]);
    }

    public function test_successful_purchase_debits_and_records_the_sale_and_reward(): void
    {
        $user = $this->makeUser(150);
        $item = $this->makeItem();

        $response = $this->actingAs($user)->postJson("/shop/buy/{$item->id}");

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertEquals(50, $user->fresh()->money);
        $this->assertSame(1, UserSale::where('user_id', $user->id)->where('shop_item_id', $item->id)->count());
        $reward = PendingReward::where('user_id', $user->id)->sole();
        $this->assertSame('pending', $reward->status);
        $this->assertSame($item->contents, $reward->contents);
        $this->assertSame('shop', $reward->source);
    }

    public function test_purchase_marks_the_reward_for_announcement_with_the_item_name_in_both_languages(): void
    {
        $user = $this->makeUser(150);
        $item = $this->makeItem();

        $this->actingAs($user)->postJson("/shop/buy/{$item->id}")->assertOk();

        $reward = PendingReward::where('user_id', $user->id)->sole();
        $this->assertTrue($reward->announce);
        $this->assertSame(['en' => 'Diamond pack', 'fr' => 'Diamond pack'], $reward->label);
    }

    public function test_promo_price_is_used_when_set(): void
    {
        $user = $this->makeUser(100);
        $item = $this->makeItem(['promo_price' => 30]);

        $this->actingAs($user)->postJson("/shop/buy/{$item->id}")->assertJson(['success' => true]);

        $this->assertEquals(70, $user->fresh()->money);
    }

    public function test_insufficient_funds_is_rejected_without_side_effects(): void
    {
        $user = $this->makeUser(99);
        $item = $this->makeItem();

        $this->actingAs($user)->postJson("/shop/buy/{$item->id}")
            ->assertOk()
            ->assertJson(['success' => false, 'message' => 'You do not have enough coins.']);

        $this->assertEquals(99, $user->fresh()->money);
        $this->assertSame(0, UserSale::count());
        $this->assertSame(0, PendingReward::count());
    }

    public function test_unique_item_cannot_be_bought_twice(): void
    {
        $user = $this->makeUser(1000);
        $item = $this->makeItem(['is_unique' => true]);

        $this->actingAs($user)->postJson("/shop/buy/{$item->id}")->assertJson(['success' => true]);
        $this->actingAs($user)->postJson("/shop/buy/{$item->id}")
            ->assertJson(['success' => false, 'message' => 'You already own this item.']);

        $this->assertEquals(900, $user->fresh()->money);
        $this->assertSame(1, UserSale::count());
    }

    public function test_item_without_typed_contents_is_rejected(): void
    {
        $user = $this->makeUser(1000);
        $item = $this->makeItem(['contents' => null]);

        $this->actingAs($user)->postJson("/shop/buy/{$item->id}")
            ->assertJson(['success' => false, 'message' => 'This item is not configured for delivery.']);

        $this->assertEquals(1000, $user->fresh()->money);
    }

    public function test_item_with_invalid_contents_is_rejected(): void
    {
        $user = $this->makeUser(1000);
        $item = $this->makeItem(['contents' => [['type' => 'item', 'item' => 'minecraft:diamond', 'count' => 999999]]]);

        $this->actingAs($user)->postJson("/shop/buy/{$item->id}")
            ->assertJson(['success' => false, 'message' => 'This item is not configured for delivery.']);

        $this->assertEquals(1000, $user->fresh()->money);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function looksTheGameDoesNotDraw(): array
    {
        return [
            'a hat the game does not draw, while it draws another' => [['type' => 'cosmetic', 'key' => 'arffornia:hat/hard_hat']],
            'a cosmetic missing from the catalogue' => [['type' => 'cosmetic', 'key' => 'arffornia:title/unknown']],
            'a permission of the old cosmetics mod' => [['type' => 'permission', 'node' => 'cosmetic.pet.kitten', 'value' => true]],
        ];
    }

    /** @param array<string, mixed> $look */
    #[DataProvider('looksTheGameDoesNotDraw')]
    public function test_a_look_the_game_does_not_draw_is_neither_listed_nor_sold(array $look): void
    {
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        config(['shop.cosmetics_shown_in_game' => ['arffornia:hat/straw_hat']]);
        $user = $this->makeUser(500);
        $item = $this->makeItem(['name' => 'Unseen look', 'contents' => [$look]]);

        $response = $this->actingAs($user)->postJson("/shop/buy/{$item->id}");

        $response->assertJson(['success' => false]);
        $this->assertEquals(500, $user->fresh()->money);
        $this->assertSame([0, 0], [UserSale::count(), PendingReward::count()]);
        $this->get('/shop')->assertOk()->assertDontSee('Unseen look');
    }

    public function test_a_shop_item_with_a_drawn_cosmetic_is_sold(): void
    {
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        config(['shop.cosmetics_shown_in_game' => ['arffornia:hat/hard_hat']]);
        $user = $this->makeUser(500);
        $item = $this->makeItem(['contents' => [['type' => 'cosmetic', 'key' => 'arffornia:hat/hard_hat']]]);

        $this->actingAs($user)->postJson("/shop/buy/{$item->id}")->assertOk()->assertJson(['success' => true]);
    }

    public function test_balance_is_read_from_the_database_not_from_a_stale_model(): void
    {
        $user = $this->makeUser(150);
        $item = $this->makeItem();
        $service = app(ShopItemsService::class);

        // Two copies of the same user loaded before any purchase, as two concurrent requests would have.
        $first = User::find($user->id);
        $second = User::find($user->id);

        $this->assertTrue($service->purchaseItem($first, $item)['success']);
        $result = $service->purchaseItem($second, $item);

        $this->assertFalse($result['success']);
        $this->assertSame('You do not have enough coins.', $result['message']);
        $this->assertEquals(50, $user->fresh()->money);
        $this->assertSame(1, UserSale::count());
        $this->assertGreaterThanOrEqual(0, $user->fresh()->money);
    }

    public function test_purchase_requires_authentication(): void
    {
        $item = $this->makeItem();

        $this->postJson("/shop/buy/{$item->id}")->assertUnauthorized();
        $this->assertSame(0, UserSale::count());
    }
}
