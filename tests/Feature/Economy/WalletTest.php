<?php

namespace Tests\Feature\Economy;

use App\Economy\InsufficientArffs;
use App\Economy\Wallet;
use App\Models\MoneyLedgerEntry;
use App\Models\PendingReward;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Rewards\RewardGrants;
use App\Services\ShopItemsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create(['number' => 1]);
        $this->wallet = app(Wallet::class);
    }

    private function player(): User
    {
        return app(UserRepository::class)->createUser('Steve', bin2hex(random_bytes(16)));
    }

    private function assertLedgerMatchesBalance(User $user): void
    {
        $this->assertSame((int) MoneyLedgerEntry::where('user_id', $user->id)->sum('delta'), (int) $user->fresh()->money);
    }

    public function test_a_new_account_gets_the_starting_balance_as_a_ledger_entry(): void
    {
        $user = $this->player();

        $this->assertSame(500, $this->wallet->balance($user));
        $this->assertDatabaseHas('money_ledger', ['user_id' => $user->id, 'reason' => 'start', 'delta' => 500, 'idempotency_key' => "start:user:{$user->id}"]);
    }

    public function test_the_same_idempotency_key_credits_once(): void
    {
        $user = $this->player();

        $first = $this->wallet->credit($user, 100, Wallet::REASON_EVENT, 'event:summer');
        $second = $this->wallet->credit($user, 100, Wallet::REASON_EVENT, 'event:summer');

        $this->assertFalse($first->replayed);
        $this->assertTrue($second->replayed);
        $this->assertSame($first->entry->id, $second->entry->id);
        $this->assertSame(600, $this->wallet->balance($user));
        $this->assertLedgerMatchesBalance($user);
    }

    public function test_a_debit_never_takes_the_balance_below_zero(): void
    {
        $user = $this->player();

        try {
            $this->wallet->debit($user, 501, Wallet::REASON_COSMETIC_BUY, 'buy:1');
            $this->fail('Expected InsufficientArffs');
        } catch (InsufficientArffs $e) {
            $this->assertSame(500, $e->balance);
        }

        $this->assertSame(500, $this->wallet->balance($user));
        $this->assertDatabaseMissing('money_ledger', ['idempotency_key' => 'buy:1']);
    }

    public function test_a_refund_may_take_the_balance_below_zero(): void
    {
        $user = $this->player();

        $this->wallet->debit($user, 1200, Wallet::REASON_REFUND, 'refund:1');

        $this->assertSame(-700, $this->wallet->balance($user));
        $this->assertLedgerMatchesBalance($user);
    }

    public function test_a_key_of_another_account_is_refused(): void
    {
        $alice = $this->player();
        $bob = $this->player();
        $this->wallet->credit($alice, 10, Wallet::REASON_EVENT, 'shared-key');

        $this->expectException(\LogicException::class);
        $this->wallet->credit($bob, 10, Wallet::REASON_EVENT, 'shared-key');
    }

    public function test_a_key_replayed_for_another_amount_is_refused(): void
    {
        $user = $this->player();
        $this->wallet->credit($user, 10, Wallet::REASON_EVENT, 'event:a');

        $this->expectException(\LogicException::class);
        $this->wallet->credit($user, 20, Wallet::REASON_EVENT, 'event:a');
    }

    public function test_a_shop_item_holding_arffs_is_not_sold(): void
    {
        $user = $this->player();
        $item = ShopItem::create([
            'name' => 'Arffs', 'description' => 'Loop', 'img_url' => 'a.png', 'category_id' => 1,
            'real_price' => 10, 'promo_price' => 0, 'is_unique' => false,
            'contents' => [['type' => 'currency', 'amount' => 1000]],
        ]);

        $result = app(ShopItemsService::class)->purchaseItem($user, $item);

        $this->assertFalse($result['success']);
        $this->assertSame(500, $this->wallet->balance($user));
    }

    public function test_an_unknown_reason_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->wallet->credit($this->player(), 10, 'gift', 'k1');
    }

    public function test_the_daily_cap_grants_only_what_is_left_and_resets_the_next_day(): void
    {
        $user = $this->player();
        Carbon::setTestNow('2026-12-08 10:00:00');

        $this->wallet->creditCapped($user, 250, Wallet::REASON_MARKET, 'm1', 300);
        $second = $this->wallet->creditCapped($user, 250, Wallet::REASON_MARKET, 'm2', 300);
        $third = $this->wallet->creditCapped($user, 250, Wallet::REASON_MARKET, 'm3', 300);

        $this->assertSame(50, $second->entry->delta);
        $this->assertNull($third);

        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->assertSame(250, $this->wallet->creditCapped($user, 250, Wallet::REASON_MARKET, 'm4', 300)->entry->delta);
        $this->assertLedgerMatchesBalance($user);
    }

    public function test_a_currency_reward_is_credited_when_it_is_queued_and_only_once(): void
    {
        $user = $this->player();
        $grants = app(RewardGrants::class);

        $first = $grants->queue($user, [['type' => 'currency', 'amount' => 100], ['type' => 'item', 'item' => 'minecraft:cake', 'count' => 1]], PendingReward::SOURCE_EVENT, 'event:cake:'.$user->id);
        $second = $grants->queue($user, [['type' => 'currency', 'amount' => 100]], PendingReward::SOURCE_EVENT, 'event:cake:'.$user->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(600, $this->wallet->balance($user));
        $this->assertDatabaseHas('money_ledger', ['user_id' => $user->id, 'reason' => 'event', 'ref' => "pending_reward:{$first->id}"]);
        $this->assertSame(['give {player} minecraft:cake 1'], $first->commands);
    }

    public function test_a_currency_entry_needs_a_positive_amount(): void
    {
        $this->expectException(ValidationException::class);
        app(RewardGrants::class)->queue($this->player(), [['type' => 'currency', 'amount' => 0]], PendingReward::SOURCE_EVENT, null);
    }

    public function test_a_shop_purchase_writes_a_ledger_debit(): void
    {
        $user = $this->player();
        $item = ShopItem::create([
            'name' => 'Cake', 'description' => 'A cake', 'img_url' => 'cake.png', 'category_id' => 1,
            'real_price' => 120, 'promo_price' => 0, 'is_unique' => false,
            'contents' => [['type' => 'item', 'item' => 'minecraft:cake', 'count' => 1]],
        ]);

        $result = app(ShopItemsService::class)->purchaseItem($user, $item);

        $this->assertTrue($result['success']);
        $this->assertSame(380, $this->wallet->balance($user));
        $this->assertDatabaseHas('money_ledger', ['user_id' => $user->id, 'reason' => 'shop', 'delta' => -120]);
        $this->assertLedgerMatchesBalance($user);
    }
}
