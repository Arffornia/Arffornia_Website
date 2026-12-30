<?php

namespace Tests\Feature;

use App\Cosmetics\Wardrobe;
use App\Economy\Wallet;
use App\Models\Cosmetic;
use App\Models\MoneyLedgerEntry;
use App\Models\PendingReward;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Buying a cosmetic with coins and getting a refund, from the site (spec 027). */
class CosmeticPurchasePageTest extends TestCase
{
    use RefreshDatabase;

    private const HAT = 'arffornia:hat/hard_hat';

    private const FLAMES = 'arffornia:rocket_livery/flames';

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        Stage::factory()->create(['number' => 1]);
        config(['shop.cosmetics_shown_in_game' => [self::HAT, self::FLAMES], 'ratelimit.shop_buy' => 100]);
        Cosmetic::whereKey([self::HAT, self::FLAMES])->update(['price' => 600]);
        $this->player = $this->funded(1000);
        $this->withUnencryptedCookie('locale', 'en');
    }

    private function funded(int $coins): User
    {
        $user = User::factory()->create(['role' => 'user', 'money' => 0]);
        app(Wallet::class)->credit($user, $coins, Wallet::REASON_START, "start:{$user->id}");

        return $user;
    }

    private function buy(int $purchase = 1, int $price = 600, string $key = self::HAT): TestResponse
    {
        return $this->actingAs($this->player)->post("/shop/cosmetics/$key", ['price' => $price, 'purchase' => $purchase]);
    }

    private function refund(int $purchase = 1, string $key = self::HAT): TestResponse
    {
        return $this->actingAs($this->player)->post("/wardrobe/refund/$key", ['purchase' => $purchase]);
    }

    private function assertCoins(int $coins, ?User $player = null): void
    {
        $player ??= $this->player;
        $this->assertSame($coins, (int) $player->fresh()->money);
        $this->assertSame($coins, (int) MoneyLedgerEntry::where('user_id', $player->id)->sum('delta'));
    }

    private function owns(string $key = self::HAT): bool
    {
        return app(Wardrobe::class)->owned($this->player)->contains('cosmetic_key', $key);
    }

    public function test_the_shop_has_no_buy_button_while_the_game_draws_nothing(): void
    {
        config(['shop.cosmetics_shown_in_game' => []]);

        $this->actingAs($this->player)->get('/shop')->assertDontSee('/shop/cosmetics/', false);
        $this->get('/shop/cosmetics/'.self::HAT)->assertRedirect('/shop');
        $this->buy()->assertRedirect('/shop');

        $this->assertCoins(1000);
    }

    public function test_only_a_cosmetic_for_sale_has_a_buy_button_and_an_owned_one_says_so(): void
    {
        $page = $this->actingAs($this->player)->get('/shop')->assertSee('Buy: Station Hard Hat')->assertDontSee('Already yours');
        $this->assertSame(2, substr_count((string) $page->getContent(), '/shop/cosmetics/'));

        $this->buy();

        $this->get('/shop')->assertSee('Already yours')->assertDontSee('Buy: Station Hard Hat');
    }

    /** @return array<string, array{string, list<string>, string}> */
    public static function confirmations(): array
    {
        return [
            'en' => ['en', ['Price', '600 coins', 'You have', '1,000 coins', 'You will have left', '400 coins', '24 hours to get a refund', 'Confirm the purchase'], 'It is yours: Station Hard Hat. You have 400 coins left.'],
            'fr' => ['fr', ['Prix', '600 coins', 'Tu as', 'coins', 'Il te restera', '400 coins', 'tu as 24 h pour te faire rembourser', 'Confirmer l’achat'], 'Il te reste 400 coins.'],
        ];
    }

    /** @param list<string> $texts */
    #[DataProvider('confirmations')]
    public function test_the_confirmation_shows_the_price_the_balance_and_what_is_left_then_buys(string $locale, array $texts, string $done): void
    {
        $this->withUnencryptedCookie('locale', $locale);
        $this->actingAs($this->player)->get('/shop/cosmetics/'.self::HAT)->assertOk()->assertSeeInOrder($texts);
        $this->assertCoins(1000);

        $this->followingRedirects()->buy()->assertSee($done);

        $this->assertCoins(400);
        $this->assertTrue($this->owns());
        $this->assertSame([], app(Wardrobe::class)->loadout($this->player), 'wearing stays a separate choice');
    }

    public function test_a_repeated_order_is_charged_once_and_says_the_item_is_theirs(): void
    {
        $this->buy();

        $this->followingRedirects()->buy()->assertSee('It is yours: Station Hard Hat.');

        $this->assertCoins(400);
    }

    public function test_an_old_order_sent_again_after_the_refund_does_not_buy_again(): void
    {
        $this->buy();
        $this->refund();

        $this->followingRedirects()->buy()->assertSee('This order was already used.')->assertSee('this time there will be no refund');

        $this->assertCoins(1000);
        $this->assertFalse($this->owns());
    }

    public function test_a_confirmation_page_from_before_a_players_reset_is_refused_after_it(): void
    {
        $this->buy();
        app(Wardrobe::class)->grant($this->player, self::HAT, PendingReward::SOURCE_STREAK);
        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();
        $start = (int) config('shop.starting_money');
        Cosmetic::whereKey(self::HAT)->update(['price' => $start]);

        $this->followingRedirects()->buy(price: $start)->assertSee('This order was already used.');

        $this->assertCoins($start);
        $this->assertFalse($this->owns());
    }

    public function test_the_page_shown_after_a_players_reset_buys_and_refunds_under_a_new_number(): void
    {
        $this->buy();
        app(Wardrobe::class)->grant($this->player, self::HAT, PendingReward::SOURCE_STREAK);
        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();
        $start = (int) config('shop.starting_money');
        Cosmetic::whereKey(self::HAT)->update(['price' => $start]);

        $this->actingAs($this->player)->get('/shop/cosmetics/'.self::HAT)->assertOk()->assertSee('name="purchase" value="2"', false);
        $this->buy(2, $start);
        $this->assertCoins(0);

        $this->refund(2);
        $this->assertCoins($start);
        $this->assertFalse($this->owns());
        $this->assertSame(3, $this->nextPurchase());
    }

    public function test_a_purchase_numbered_before_the_ledger_rule_keeps_its_number_and_the_next_one_is_new(): void
    {
        $this->buy();
        MoneyLedgerEntry::create([
            'user_id' => $this->player->id, 'delta' => 0, 'reason' => Wallet::REASON_COSMETIC_BUY, 'ref' => self::HAT,
            'idempotency_key' => 'reset:20261230000000000:entry:1',
        ]);

        $this->buy();
        $this->assertCoins(400);
        $this->refund();
        $this->assertCoins(1000);

        $this->assertSame(3, $this->nextPurchase());
        $this->buy(3);
        $this->assertCoins(400);
    }

    public function test_purchases_of_another_item_or_by_another_player_do_not_change_the_number(): void
    {
        app(Wardrobe::class)->buy($this->funded(1000), self::HAT);
        $this->buy(key: self::FLAMES);

        $this->assertSame(1, $this->nextPurchase());
    }

    private function nextPurchase(): int
    {
        return app(Wardrobe::class)->offer($this->player, Cosmetic::findOrFail(self::HAT))->purchase;
    }

    public function test_a_price_that_changed_since_the_confirmation_is_never_charged(): void
    {
        Cosmetic::whereKey(self::HAT)->update(['price' => 700]);

        $this->followingRedirects()->buy()->assertSee('The price has changed.')->assertSee('700 coins');
        $this->assertCoins(1000);

        $this->buy(price: 1);
        $this->assertCoins(1000);
    }

    public function test_an_order_without_the_confirmed_offer_is_refused(): void
    {
        $this->actingAs($this->player)->post('/shop/cosmetics/'.self::HAT)->assertSessionHasErrors(['price', 'purchase']);

        $this->assertCoins(1000);
    }

    public function test_too_few_coins_says_how_many_are_missing_and_buys_nothing(): void
    {
        $this->player = $this->funded(150);

        $this->actingAs($this->player)->get('/shop/cosmetics/'.self::HAT)->assertSeeInOrder(['You are short of', '450 coins', 'You do not have enough coins'])->assertDontSee('Confirm the purchase');
        $this->followingRedirects()->buy()->assertSee('Not enough coins.');

        $this->assertCoins(150);
        $this->assertFalse($this->owns());
    }

    public function test_a_locked_shop_says_so_and_buys_nothing(): void
    {
        $this->player->forceFill(['shop_locked_at' => now()])->save();

        $this->actingAs($this->player)->get('/shop/cosmetics/'.self::HAT)->assertSee('locked because of a payment dispute')->assertDontSee('balance is negative')->assertDontSee('Confirm the purchase');
        $this->followingRedirects()->buy()->assertSee('locked because of a payment dispute');

        $this->assertCoins(1000);
    }

    public function test_a_dispute_is_named_even_when_the_balance_is_negative_and_a_negative_balance_alone_says_so(): void
    {
        app(Wallet::class)->debit($this->player, 1500, Wallet::REASON_REFUND, 'refund:test');
        $this->actingAs($this->player)->get('/shop/cosmetics/'.self::HAT)->assertSee('balance is negative');

        $this->player->forceFill(['shop_locked_at' => now()])->save();

        $this->get('/shop/cosmetics/'.self::HAT)->assertSee('locked because of a payment dispute')->assertDontSee('balance is negative');
    }

    public function test_an_item_the_player_earned_cannot_be_bought(): void
    {
        app(Wardrobe::class)->grant($this->player, self::HAT, 'admin');

        $this->followingRedirects()->actingAs($this->player)->get('/shop/cosmetics/'.self::HAT)->assertSee('You already own this cosmetic.');
        $this->followingRedirects()->buy()->assertSee('You already own this cosmetic.');

        $this->assertCoins(1000);
    }

    public function test_an_item_withdrawn_after_the_confirmation_is_not_charged(): void
    {
        $this->actingAs($this->player)->get('/shop/cosmetics/'.self::HAT)->assertOk();
        Cosmetic::whereKey(self::HAT)->update(['status' => Cosmetic::STATUS_RETIRED]);

        $this->followingRedirects()->buy()->assertSee('This item is not for sale right now. Nothing was paid.');

        $this->assertCoins(1000);
    }

    public function test_a_repeated_order_of_an_item_withdrawn_since_still_says_it_was_bought(): void
    {
        $this->buy();
        Cosmetic::whereKey(self::HAT)->update(['status' => Cosmetic::STATUS_RETIRED]);

        $this->followingRedirects()->buy()->assertSee('It is yours: Station Hard Hat.')->assertDontSee('Nothing was paid');

        $this->assertCoins(400);
    }

    public function test_an_unknown_item_or_one_hidden_from_the_shop_is_not_sold(): void
    {
        config(['shop.cosmetics_shown_in_game' => ['arffornia:pet/capsule_pup_supporter'], 'payments.enabled' => false]);
        Cosmetic::whereKey('arffornia:pet/capsule_pup_supporter')->update(['price' => 10]);

        $this->buy(price: 10, key: 'arffornia:pet/capsule_pup_supporter')->assertRedirect('/shop');
        $this->buy(key: 'arffornia:hat/nothing')->assertRedirect('/shop');

        $this->assertCoins(1000);
    }

    public function test_a_visitor_signs_in_first_and_comes_back_to_the_item(): void
    {
        $this->get('/shop')->assertSee('Sign in to buy: Station Hard Hat');

        $this->get('/shop/cosmetics/'.self::HAT)->assertRedirect(route('login'))->assertSessionHas('url.intended', url('/shop/cosmetics/'.self::HAT));
        $this->post('/shop/cosmetics/'.self::HAT, ['price' => 600, 'purchase' => 1])->assertRedirect(route('login'));
        $this->post('/wardrobe/refund/'.self::HAT, ['purchase' => 1])->assertRedirect(route('login'));
    }

    public function test_orders_and_refunds_share_the_purchase_rate_limit(): void
    {
        config(['ratelimit.shop_buy' => 2]);
        $this->buy();
        $this->refund();

        $this->buy(2)->assertStatus(429);

        $this->assertCoins(1000);
    }

    public function test_a_refund_says_until_when_gives_the_coins_back_once_and_takes_the_item(): void
    {
        Carbon::setTestNow('2026-12-30 13:05:00');
        $this->buy();

        $this->get('/wardrobe')->assertSee('Refundable until 31 December at 14:05 (Paris time).')->assertSee('Get a refund: Station Hard Hat');
        $this->get('/wardrobe/refund/'.self::HAT)->assertSeeInOrder(['You get back', '600 coins', 'You have', '400 coins', 'You will have', '1,000 coins', 'Confirm the refund']);
        $this->followingRedirects()->refund()->assertSee('Refunded: Station Hard Hat. You now have 1,000 coins.')->assertDontSee('data-owned="hat/hard_hat"', false);
        $this->followingRedirects()->refund()->assertSee('You now have 1,000 coins.');

        $this->assertCoins(1000);
        $this->assertFalse($this->owns());
    }

    public function test_the_refund_is_told_in_french(): void
    {
        Carbon::setTestNow('2026-12-30 13:05:00');
        $this->withUnencryptedCookie('locale', 'fr');
        $this->buy();

        $this->get('/wardrobe')->assertSee('Remboursable jusqu’au 31 décembre à 14:05 (heure de Paris).')->assertSee('Me faire rembourser');
        $this->get('/wardrobe/refund/'.self::HAT)->assertSee('Confirmer le remboursement');
        $this->followingRedirects()->refund()->assertSee('Tu as maintenant');
    }

    public function test_a_worn_item_has_no_refund_even_once_taken_off(): void
    {
        $this->buy();
        $this->put('/wardrobe', ['slot' => 'hat', 'key' => self::HAT]);
        $this->put('/wardrobe', ['slot' => 'hat', 'key' => '']);

        $this->get('/wardrobe')->assertDontSee('/wardrobe/refund/', false);
        $this->get('/wardrobe/refund/'.self::HAT)->assertRedirect(route('wardrobe'));
        $this->followingRedirects()->refund()->assertSee('This purchase can no longer be undone.');

        $this->assertCoins(400);
        $this->assertTrue($this->owns());
    }

    public function test_after_24_hours_there_is_no_refund(): void
    {
        $this->buy();
        $this->travel(24 * 60 + 1)->minutes();

        $this->get('/wardrobe')->assertDontSee('/wardrobe/refund/', false);
        $this->refund();

        $this->assertCoins(400);
        $this->assertTrue($this->owns());
    }

    public function test_an_item_is_refunded_once_only_even_when_bought_again(): void
    {
        $this->buy();
        $this->refund();
        $this->actingAs($this->player)->get('/shop/cosmetics/'.self::HAT)->assertSee('this time there will be no refund');
        $this->buy(2);

        $this->get('/wardrobe')->assertDontSee('/wardrobe/refund/', false);
        $this->refund(1);
        $this->refund(2);

        $this->assertCoins(400);
        $this->assertTrue($this->owns());
    }

    public function test_an_old_refund_form_does_not_refund_a_later_purchase(): void
    {
        $this->buy();
        app(Wardrobe::class)->revoke($this->player, self::HAT, 'admin');
        app(Wallet::class)->credit($this->player, 600, Wallet::REASON_ADMIN, 'test:more');
        $this->buy(2);

        $this->refund(1);

        $this->assertCoins(400);
        $this->assertTrue($this->owns());
    }

    public function test_the_first_of_a_month_is_written_the_french_way(): void
    {
        Carbon::setTestNow('2026-12-31 13:05:00');
        $this->withUnencryptedCookie('locale', 'fr');
        $this->buy();

        $this->get('/wardrobe')->assertSee('jusqu’au 1er janvier à 14:05')->assertSee('La boutique montre les autres.');
    }

    public function test_the_purchase_of_another_player_cannot_be_refunded(): void
    {
        $other = $this->funded(1000);
        app(Wardrobe::class)->buy($other, self::HAT);

        $this->actingAs($this->player)->get('/wardrobe/refund/'.self::HAT)->assertRedirect(route('wardrobe'));
        $this->post('/wardrobe/refund/'.self::HAT, ['purchase' => 1, 'user_id' => $other->id, 'uuid' => $other->uuid]);

        $this->assertCoins(1000);
        $this->assertCoins(400, $other);
        $this->assertCount(1, app(Wardrobe::class)->owned($other));
    }

    public function test_a_rocket_paint_is_refundable_too(): void
    {
        $this->buy(key: self::FLAMES)->assertRedirect(route('wardrobe').'#slot-team');

        $this->get('/wardrobe')->assertSee('Get a refund: Flame rocket')->assertDontSee('Once you choose it');
        $this->refund(key: self::FLAMES);

        $this->assertCoins(1000);
    }
}
