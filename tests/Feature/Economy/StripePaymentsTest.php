<?php

namespace Tests\Feature\Economy;

use App\Accounts\PlayerAccounts;
use App\Economy\Wallet;
use App\Models\Payment;
use App\Models\PendingReward;
use App\Models\User;
use App\Payments\Payments;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Stripe\ApiRequestor;
use Tests\Feature\Api\ApiTestCase;
use Tests\Support\FakeStripeHttpClient;

class StripePaymentsTest extends ApiTestCase
{
    private const WEBHOOK_SECRET = 'whsec_test_only_not_a_real_secret';

    private FakeStripeHttpClient $stripe;

    private int $events = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 12:00:00');
        config([
            'payments.enabled' => true,
            'services.stripe.secret' => 'rk_test_only_not_a_real_key',
            'services.stripe.webhook_secret' => self::WEBHOOK_SECRET,
            'shop.cosmetics_shown_in_game' => ['arffornia:title/supporter', 'arffornia:name_colour/supporter_gold', 'arffornia:hat/hard_hat_gold', 'arffornia:pet/capsule_pup_supporter'],
        ]);
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        $this->stripe = new FakeStripeHttpClient;
        ApiRequestor::setHttpClient($this->stripe);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function buyer(int $balance = 0): User
    {
        $player = $this->player(['money' => 0]);
        if ($balance > 0) {
            app(Wallet::class)->credit($player, $balance, Wallet::REASON_START, "start:user:{$player->id}");
        }

        return $player->fresh();
    }

    private function checkout(User $player, string $product = 'arffs_small', bool $waiver = true): TestResponse
    {
        return $this->actingAs($player)->post("/shop/checkout/{$product}", $waiver ? ['waiver' => '1'] : []);
    }

    /** Opens and pays a session; returns its id. */
    private function paidSession(User $player, string $product = 'arffs_small', string $intent = 'pi_test_1'): string
    {
        $this->checkout($player, $product)->assertRedirect();
        $session = (string) Payment::latest('id')->value('stripe_checkout_session_id');
        $this->stripe->pay($session, $intent);

        return $session;
    }

    /** @param array<string, mixed> $object */
    private function webhook(string $type, array $object, ?string $eventId = null, ?int $signedAt = null, ?string $secret = null): TestResponse
    {
        $payload = json_encode([
            'id' => $eventId ?? 'evt_test_'.(++$this->events), 'object' => 'event', 'type' => $type,
            'created' => now()->getTimestamp(), 'data' => ['object' => $object],
        ]);
        $timestamp = $signedAt ?? time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret ?? self::WEBHOOK_SECRET);

        return $this->call('POST', '/api/payments/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }

    public function test_checkout_creates_a_payment_and_redirects_to_a_stripe_session(): void
    {
        $player = $this->buyer();

        $response = $this->checkout($player);

        $payment = Payment::sole();
        $response->assertRedirect("https://checkout.stripe.com/c/pay/{$payment->stripe_checkout_session_id}");
        $this->assertSame('created', $payment->status);
        $this->assertNotNull($payment->withdrawal_waiver_at);
        $params = $this->stripe->requests[0]['params'];
        $this->assertSame('payment', $params['mode']);
        $this->assertSame((string) $player->id, $params['client_reference_id']);
        $this->assertSame(['payment_id' => (string) $payment->id], $params['metadata']);
        $this->assertSame(['terms_of_service' => 'required'], $params['consent_collection']);
        $this->assertSame(['currency' => 'eur', 'unit_amount' => 500, 'tax_behavior' => 'inclusive'], array_intersect_key($params['line_items'][0]['price_data'], array_flip(['currency', 'unit_amount', 'tax_behavior'])));
        $this->assertStringContainsString('session_id={CHECKOUT_SESSION_ID}', $params['success_url']);
        $this->assertSame(["checkout:{$payment->id}"], $this->stripe->idempotencyKeys());
    }

    public function test_checkout_is_refused_when_payments_are_off_or_the_waiver_is_not_ticked(): void
    {
        $player = $this->buyer();

        $this->checkout($player, waiver: false)->assertRedirect(route('shop.arffs'));
        config(['payments.enabled' => false]);
        $this->checkout($player)->assertRedirect('/shop');
        $this->post('/shop/checkout/arffs_small', ['waiver' => '1'])->assertRedirect();

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame([], $this->stripe->requests);
    }

    public function test_the_monthly_cap_stops_a_checkout_before_any_session_is_created(): void
    {
        $player = $this->buyer();
        foreach ([1, 2] as $i) {
            $this->webhook('checkout.session.completed', ['id' => $this->paidSession($player, 'arffs_large', "pi_test_{$i}")])->assertOk();
        }

        $this->checkout($player, 'arffs_large')->assertRedirect(route('shop.arffs'));
        $this->checkout($player, 'arffs_medium')->assertRedirect();

        $this->assertSame(3, Payment::count());
        $this->checkout($player, 'arffs_small')->assertRedirect(route('shop.arffs'));
        $this->assertSame(3, Payment::count(), 'an open session counts against the cap');
        $this->assertCount(3, array_filter($this->stripe->requests, fn ($r) => $r['method'] === 'post'));

        Carbon::setTestNow('2027-01-01 00:30:00');
        $this->checkout($player, 'arffs_large')->assertRedirect();
        $this->assertSame(4, Payment::count());
    }

    public function test_a_paid_session_credits_once_whatever_the_webhook_replays(): void
    {
        $player = $this->buyer();
        $session = $this->paidSession($player);

        $this->webhook('checkout.session.completed', ['id' => $session], 'evt_same')->assertOk();
        $this->webhook('checkout.session.completed', ['id' => $session], 'evt_same')->assertOk();
        $this->webhook('checkout.session.async_payment_succeeded', ['id' => $session])->assertOk();
        $this->actingAs($player)->get("/shop/checkout/return?session_id={$session}")->assertRedirect(route('shop.arffs'));

        $this->assertSame(1200, $player->fresh()->money);
        $payment = Payment::sole();
        $this->assertSame('paid', $payment->status);
        $this->assertTrue($payment->tos_accepted);
        $this->assertSame('pi_test_1', $payment->stripe_payment_intent_id);
        $this->assertDatabaseHas('money_ledger', ['user_id' => $player->id, 'reason' => 'purchase', 'delta' => 1200]);
        $this->assertDatabaseHas('stripe_events', ['id' => 'evt_same']);
    }

    public function test_the_return_page_fulfils_before_the_webhook_and_only_for_the_buyer(): void
    {
        $player = $this->buyer();
        $other = $this->buyer();
        $session = $this->paidSession($player);

        $this->actingAs($other)->get("/shop/checkout/return?session_id={$session}")->assertRedirect();
        $this->assertSame(0, $player->fresh()->money);

        $this->actingAs($player)->get("/shop/checkout/return?session_id={$session}")->assertRedirect();
        $this->webhook('checkout.session.completed', ['id' => $session])->assertOk();

        $this->assertSame(1200, $player->fresh()->money);
    }

    public function test_an_unpaid_session_is_not_fulfilled_and_an_expired_one_is_closed(): void
    {
        $player = $this->buyer();
        $this->checkout($player)->assertRedirect();
        $session = (string) Payment::sole()->stripe_checkout_session_id;

        $this->webhook('checkout.session.completed', ['id' => $session])->assertOk();
        $this->assertSame(0, $player->fresh()->money);

        $this->webhook('checkout.session.expired', ['id' => $session])->assertOk();
        $this->assertSame('expired', Payment::sole()->status);
    }

    public function test_a_bad_or_stale_signature_is_refused(): void
    {
        $player = $this->buyer();
        $session = $this->paidSession($player);

        $this->webhook('checkout.session.completed', ['id' => $session], secret: 'whsec_wrong')->assertStatus(400);
        $this->webhook('checkout.session.completed', ['id' => $session], signedAt: time() - 301)->assertStatus(400);
        $this->call('POST', '/api/payments/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(400);

        $this->assertSame(0, $player->fresh()->money);
        $this->assertDatabaseCount('stripe_events', 0);
    }

    public function test_a_full_refund_takes_the_arffs_back_even_below_zero_and_locks_the_shop(): void
    {
        $player = $this->buyer();
        $this->webhook('checkout.session.completed', ['id' => $this->paidSession($player)])->assertOk();
        app(Wallet::class)->debit($player->fresh(), 1000, Wallet::REASON_COSMETIC_BUY, 'spent:1');

        $charge = ['id' => 'ch_1', 'object' => 'charge', 'payment_intent' => 'pi_test_1', 'amount' => 500, 'amount_refunded' => 500];
        $this->webhook('charge.refunded', $charge)->assertOk();
        $this->webhook('charge.refunded', $charge)->assertOk();

        $this->assertSame(-1000, $player->fresh()->money);
        $this->assertSame('refunded', Payment::sole()->status);
        $this->actingAs($player)->postJson('/api/shop/cosmetics/arffornia:name_colour/copper/buy')->assertForbidden();
    }

    public function test_a_refund_before_the_fulfilment_is_left_for_stripe_to_retry(): void
    {
        $player = $this->buyer();
        $session = $this->paidSession($player);
        $charge = ['id' => 'ch_1', 'object' => 'charge', 'payment_intent' => 'pi_test_1', 'amount' => 500, 'amount_refunded' => 500];

        $this->webhook('charge.refunded', $charge, 'evt_early')->assertStatus(409);
        $this->assertDatabaseMissing('stripe_events', ['id' => 'evt_early']);

        $this->webhook('checkout.session.completed', ['id' => $session])->assertOk();
        $this->webhook('charge.refunded', $charge, 'evt_early')->assertOk();
        $this->assertSame(0, $player->fresh()->money);
    }

    public function test_a_dispute_takes_the_arffs_and_the_supporter_items_back_and_a_won_dispute_returns_them(): void
    {
        $player = $this->buyer();
        $this->webhook('checkout.session.completed', ['id' => $this->paidSession($player, 'supporter')])->assertOk();
        $this->assertSame(1500, $player->fresh()->money);
        $this->assertDatabaseHas('cosmetic_entitlements', ['user_id' => $player->id, 'cosmetic_key' => 'arffornia:title/supporter', 'revoked_at' => null]);

        $dispute = ['id' => 'dp_1', 'object' => 'dispute', 'payment_intent' => 'pi_test_1', 'status' => 'needs_response'];
        $this->webhook('charge.dispute.created', $dispute)->assertOk();

        $this->assertSame(0, $player->fresh()->money);
        $this->assertNotNull($player->fresh()->shop_locked_at);
        $this->assertDatabaseMissing('cosmetic_entitlements', ['user_id' => $player->id, 'cosmetic_key' => 'arffornia:title/supporter', 'revoked_at' => null]);
        $this->checkout($player, 'arffs_small')->assertRedirect(route('shop.arffs'));

        $this->webhook('charge.dispute.closed', ['status' => 'won'] + $dispute)->assertOk();

        $this->assertSame(1500, $player->fresh()->money);
        $this->assertNull($player->fresh()->shop_locked_at);
        $this->assertSame('paid', Payment::sole()->status);
        $this->assertDatabaseHas('cosmetic_entitlements', ['user_id' => $player->id, 'cosmetic_key' => 'arffornia:title/supporter', 'revoked_at' => null]);
    }

    public function test_a_refund_then_a_dispute_never_takes_the_arffs_twice(): void
    {
        $player = $this->buyer(5000);
        $this->webhook('checkout.session.completed', ['id' => $this->paidSession($player)])->assertOk();

        $this->webhook('charge.refunded', ['id' => 'ch_1', 'object' => 'charge', 'payment_intent' => 'pi_test_1', 'amount' => 500, 'amount_refunded' => 500])->assertOk();
        $this->webhook('charge.dispute.created', ['id' => 'dp_1', 'object' => 'dispute', 'payment_intent' => 'pi_test_1', 'status' => 'needs_response'])->assertOk();

        $this->assertSame(5000, $player->fresh()->money);
    }

    public function test_a_refund_during_a_dispute_gives_nothing_back_and_a_lost_dispute_keeps_the_shop_locked(): void
    {
        $player = $this->buyer();
        $this->webhook('checkout.session.completed', ['id' => $this->paidSession($player)])->assertOk();
        $dispute = ['id' => 'dp_1', 'object' => 'dispute', 'payment_intent' => 'pi_test_1', 'status' => 'needs_response'];
        $this->webhook('charge.dispute.created', $dispute)->assertOk();

        $this->webhook('charge.refunded', ['id' => 'ch_1', 'object' => 'charge', 'payment_intent' => 'pi_test_1', 'amount' => 500, 'amount_refunded' => 250])->assertOk();
        $this->assertSame(0, $player->fresh()->money);
        $this->webhook('charge.dispute.closed', ['status' => 'lost'] + $dispute)->assertOk();

        $this->assertSame(0, $player->fresh()->money);
        $this->assertNotNull($player->fresh()->shop_locked_at);
    }

    public function test_an_inquiry_closed_with_a_warning_gives_the_arffs_back(): void
    {
        $player = $this->buyer();
        $this->webhook('checkout.session.completed', ['id' => $this->paidSession($player)])->assertOk();
        $dispute = ['id' => 'du_1', 'object' => 'dispute', 'payment_intent' => 'pi_test_1', 'status' => 'warning_needs_response'];
        $this->webhook('charge.dispute.created', $dispute)->assertOk();

        $this->webhook('charge.dispute.closed', ['status' => 'warning_closed'] + $dispute)->assertOk();

        $this->assertSame(1200, $player->fresh()->money);
        $this->assertNull($player->fresh()->shop_locked_at);
    }

    public function test_a_dispute_created_event_arriving_after_the_close_takes_nothing(): void
    {
        $player = $this->buyer();
        $this->webhook('checkout.session.completed', ['id' => $this->paidSession($player)])->assertOk();
        $dispute = ['id' => 'dp_1', 'object' => 'dispute', 'payment_intent' => 'pi_test_1'];

        $this->webhook('charge.dispute.closed', ['status' => 'won'] + $dispute)->assertOk();
        $this->webhook('charge.dispute.created', ['status' => 'needs_response'] + $dispute)->assertOk();

        $this->assertSame(1200, $player->fresh()->money);
        $this->assertNull($player->fresh()->shop_locked_at);
    }

    public function test_a_charge_the_website_did_not_create_is_recorded_and_ignored(): void
    {
        $this->webhook('charge.refunded', ['id' => 'ch_x', 'object' => 'charge', 'payment_intent' => 'pi_foreign', 'amount' => 500, 'amount_refunded' => 500], 'evt_foreign')
            ->assertOk();

        $this->assertDatabaseHas('stripe_events', ['id' => 'evt_foreign']);
    }

    public function test_a_paid_session_that_does_not_match_its_payment_is_held_for_review(): void
    {
        $player = $this->buyer();
        $session = $this->paidSession($player);
        $this->stripe->sessions[$session]['amount_total'] = 499;

        $this->webhook('checkout.session.completed', ['id' => $session])->assertOk();

        $this->assertSame(0, $player->fresh()->money);
        $this->assertSame('review', Payment::sole()->status);
        $this->assertSame(['enabled' => 'false'], $this->stripe->requests[0]['params']['adaptive_pricing']);
    }

    public function test_a_payment_held_for_review_counts_in_the_cap_and_is_settled_by_an_admin_refund(): void
    {
        $player = $this->buyer();
        $admin = $this->player(['role' => 'user,admin']);
        $session = $this->paidSession($player, 'arffs_large');
        $this->stripe->sessions[$session]['currency'] = 'usd';
        $this->webhook('checkout.session.completed', ['id' => $session])->assertOk();
        $this->assertSame(2000, app(Payments::class)->spentThisMonth($player));

        $this->actingAs($admin)->postJson('/api/admin/payments/'.Payment::sole()->id.'/refund')->assertStatus(202);
        $this->webhook('charge.refunded', ['id' => 'ch_1', 'object' => 'charge', 'payment_intent' => 'pi_test_1', 'amount' => 2000, 'amount_refunded' => 2000])->assertOk();

        $this->assertSame('refunded', Payment::sole()->status);
        $this->assertSame(0, $player->fresh()->money);
        $this->assertNull($player->fresh()->shop_locked_at);
    }

    public function test_a_charge_without_a_payment_intent_is_recorded_and_ignored(): void
    {
        $this->webhook('charge.refunded', ['id' => 'ch_x', 'object' => 'charge', 'payment_intent' => null, 'amount' => 500, 'amount_refunded' => 500], 'evt_no_intent')
            ->assertOk();

        $this->assertDatabaseHas('stripe_events', ['id' => 'evt_no_intent']);
    }

    public function test_a_stripe_outage_at_checkout_frees_the_monthly_cap(): void
    {
        $player = $this->buyer();
        $this->stripe->failSessions = true;

        $this->checkout($player)->assertRedirect(route('shop.arffs'));

        $this->assertSame('failed', Payment::sole()->status);
        $this->assertSame(0, app(Payments::class)->spentThisMonth($player));
    }

    public function test_the_supporter_pack_gives_its_items_once_and_cannot_be_bought_twice(): void
    {
        $player = $this->buyer();
        $this->webhook('checkout.session.completed', ['id' => $this->paidSession($player, 'supporter')])->assertOk();

        $reward = Payment::sole()->pending_reward_id;
        $contents = PendingReward::findOrFail($reward)->contents;
        $this->assertContains(['type' => 'item', 'item' => 'minecraft:armor_stand', 'count' => 2], $contents);
        $this->assertSame('supporter', PendingReward::findOrFail($reward)->source);

        $this->checkout($player, 'supporter')->assertRedirect(route('shop.arffs'));
        $this->assertSame(1, Payment::count());
    }

    public function test_purchase_history_is_for_the_owner_and_an_admin_refund_goes_through_stripe_with_a_key(): void
    {
        $player = $this->buyer();
        $other = $this->buyer();
        $admin = $this->player(['role' => 'user,admin']);
        $this->webhook('checkout.session.completed', ['id' => $this->paidSession($player)])->assertOk();
        $payment = Payment::sole();

        $this->actingAs($player)->getJson('/api/me/purchases')->assertOk()->assertJsonPath('purchases.0.arffs', 1200)->assertJsonPath('purchases.0.status', 'paid');
        $this->actingAs($other)->getJson('/api/me/purchases')->assertOk()->assertJsonCount(0, 'purchases');
        $this->actingAs($player)->postJson("/api/admin/payments/{$payment->id}/refund")->assertForbidden();

        $this->actingAs($admin)->postJson("/api/admin/payments/{$payment->id}/refund")->assertStatus(202);
        $this->assertContains("refund:{$payment->id}", $this->stripe->idempotencyKeys());
        $this->assertSame(1200, $player->fresh()->money, 'the webhook, not the admin call, takes the Arffs back');
    }

    public function test_refunds_and_disputes_still_work_once_the_buyers_account_is_deleted(): void
    {
        $player = $this->buyer();
        $this->webhook('checkout.session.completed', ['id' => $this->paidSession($player, 'supporter')])->assertOk();
        app(PlayerAccounts::class)->delete($player->fresh());

        $this->webhook('charge.dispute.created', ['id' => 'dp_1', 'payment_intent' => 'pi_test_1', 'status' => 'needs_response'])->assertOk();
        $this->webhook('charge.dispute.closed', ['id' => 'dp_1', 'payment_intent' => 'pi_test_1', 'status' => 'won'])->assertOk();
        $this->webhook('charge.refunded', ['payment_intent' => 'pi_test_1', 'amount_refunded' => 1500])->assertOk();

        $payment = Payment::sole();
        $this->assertSame([null, Payment::STATUS_REFUNDED], [$payment->user_id, $payment->status]);
    }

    public function test_a_session_paid_after_the_account_is_deleted_waits_for_an_admin(): void
    {
        $player = $this->buyer();
        $session = $this->paidSession($player);
        app(PlayerAccounts::class)->delete($player->fresh());

        $this->webhook('checkout.session.completed', ['id' => $session])->assertOk();

        $payment = Payment::sole();
        $this->assertSame([Payment::STATUS_REVIEW, 'pi_test_1', null], [$payment->status, $payment->stripe_payment_intent_id, $payment->fulfilled_at]);
        $this->assertSame(0, PendingReward::count());
    }

    public function test_the_packs_page_shows_every_price_without_sign_in(): void
    {
        $this->get('/shop/arffs')->assertOk()->assertSee('1,200 coins')->assertSee('5.00 €')->assertSee('15.00 €');
        $this->withUnencryptedCookie('locale', 'fr')->get('/shop/arffs')->assertOk()->assertSee('5,00 €');
    }

    public function test_the_supporter_pack_is_not_sold_until_the_game_draws_all_its_cosmetics(): void
    {
        config(['shop.cosmetics_shown_in_game' => ['arffornia:title/supporter', 'arffornia:name_colour/supporter_gold', 'arffornia:hat/hard_hat_gold']]);

        $this->get('/shop/arffs')->assertOk()->assertSee('5.00 €')->assertDontSee('15.00 €');
        $this->checkout($this->buyer(), 'supporter')->assertRedirect(route('shop.arffs'));

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame([], $this->stripe->requests);
    }

    public function test_a_supporter_pack_already_paid_is_delivered_even_if_it_is_no_longer_sold(): void
    {
        $session = $this->paidSession($this->buyer(), 'supporter');
        config(['shop.cosmetics_shown_in_game' => []]);

        $this->webhook('checkout.session.completed', ['id' => $session])->assertOk();

        $this->assertNotNull(Payment::sole()->fulfilled_at);
    }

    public function test_while_payments_are_off_the_packs_page_does_not_exist_and_nothing_links_to_it(): void
    {
        config(['payments.enabled' => false]);

        foreach ([null, $this->player()] as $viewer) {
            $viewer === null ?: $this->actingAs($viewer);
            $this->get('/shop/arffs')->assertNotFound();
            foreach (['/', '/shop', '/terms', '/faq'] as $page) {
                $this->get($page)->assertOk()->assertDontSee('shop/arffs');
            }
        }
    }

    public function test_a_payment_made_before_payments_were_turned_off_is_still_delivered(): void
    {
        $player = $this->buyer();
        $session = $this->paidSession($player);
        config(['payments.enabled' => false]);

        $this->actingAs($player)->get("/shop/checkout/return?session_id={$session}")->assertRedirect('/shop');

        $this->assertNotNull(Payment::sole()->fulfilled_at);
    }

    public function test_while_sales_are_open_a_visitor_signs_in_and_a_player_buys(): void
    {
        $this->withUnencryptedCookie('locale', 'en')->get('/shop/arffs')->assertSee('Sign in to buy');
        $this->actingAs($this->player())->withUnencryptedCookie('locale', 'en')->get('/shop/arffs')
            ->assertSee(route('shop.checkout', ['product' => 'arffs_small']), false)->assertDontSee('Sign in to buy');
    }
}
