<?php

namespace Tests\Feature\Economy;

use App\Cosmetics\CosmeticRefused;
use App\Cosmetics\Wardrobe;
use App\Economy\Wallet;
use App\Models\Cosmetic;
use App\Models\CosmeticEntitlement;
use App\Models\MoneyLedgerEntry;
use App\Models\PendingReward;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Spec 027: parallel buys and undos keep `sum(money_ledger) == users.money`. Needs row locks: Postgres only.
 *
 *   DB_CONNECTION=pgsql DB_HOST=... vendor/bin/phpunit --filter CosmeticPurchaseConcurrencyTest
 */
class CosmeticPurchaseConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    private const HAT = 'arffornia:hat/hard_hat';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs Postgres (DB_CONNECTION=pgsql).');
        }
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs the pcntl extension.');
        }
    }

    /** @param callable(Wardrobe, User): void $action */
    private function inParallel(User $user, int $workers, callable $action): void
    {
        DB::disconnect();
        $children = [];
        for ($i = 0; $i < $workers; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                DB::reconnect();
                try {
                    $action(app(Wardrobe::class), User::find($user->id));
                } catch (CosmeticRefused) {
                }
                DB::disconnect();
                posix_kill(getmypid(), SIGKILL);
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::reconnect();
    }

    private function funded(): User
    {
        Stage::factory()->create(['number' => 1]);
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        config(['shop.cosmetics_shown_in_game' => [self::HAT]]);
        Cosmetic::whereKey(self::HAT)->update(['price' => 4000]);
        $user = User::factory()->create(['money' => 0]);
        app(Wallet::class)->credit($user, 10000, Wallet::REASON_START, 'start:concurrency');

        return $user;
    }

    private function assertCoins(User $user, int $coins): void
    {
        $this->assertSame($coins, (int) $user->fresh()->money);
        $this->assertSame($coins, (int) MoneyLedgerEntry::where('user_id', $user->id)->sum('delta'));
    }

    public function test_parallel_buys_and_undos_charge_and_refund_once(): void
    {
        $user = $this->funded();

        $this->inParallel($user, 4, fn (Wardrobe $w, User $u) => $w->buy($u, self::HAT));

        $this->assertSame(6000, (int) $user->fresh()->money);
        $this->assertSame(1, MoneyLedgerEntry::where('user_id', $user->id)->where('reason', 'cosmetic_buy')->count());

        $this->inParallel($user, 4, fn (Wardrobe $w, User $u) => $w->undo($u, self::HAT));

        $this->assertSame(10000, (int) $user->fresh()->money);
        $this->assertSame(10000, (int) MoneyLedgerEntry::where('user_id', $user->id)->sum('delta'));
        $this->assertNotNull(CosmeticEntitlement::where('user_id', $user->id)->value('revoked_at'));
    }

    public function test_a_double_click_on_both_confirmations_charges_and_refunds_once(): void
    {
        $user = $this->funded();
        $offer = app(Wardrobe::class)->offer($user, Cosmetic::findOrFail(self::HAT));

        $this->inParallel($user, 4, fn (Wardrobe $w, User $u) => $w->buy($u, self::HAT, $offer));
        $this->assertCoins($user, 6000);

        $this->inParallel($user, 4, fn (Wardrobe $w, User $u) => $w->undo($u, self::HAT, $offer->purchase));
        $this->assertCoins($user, 10000);

        $this->inParallel($user, 4, fn (Wardrobe $w, User $u) => $w->buy($u, self::HAT, $offer));
        $this->assertCoins($user, 10000);
    }

    public function test_after_a_players_reset_old_confirmations_never_charge_and_a_new_one_charges_once(): void
    {
        $user = $this->funded();
        $wardrobe = app(Wardrobe::class);
        $hat = Cosmetic::findOrFail(self::HAT);
        $old = $wardrobe->offer($user, $hat);
        $wardrobe->buy($user, self::HAT, $old);
        $wardrobe->grant($user, self::HAT, PendingReward::SOURCE_STREAK);
        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();
        app(Wallet::class)->credit($user, 10000, Wallet::REASON_ADMIN, 'after-reset');
        $coins = (int) config('shop.starting_money') + 10000;

        $this->inParallel($user, 4, fn (Wardrobe $w, User $u) => $w->buy($u, self::HAT, $old));
        $this->assertCoins($user, $coins);

        $new = $wardrobe->offer($user, $hat);
        $this->inParallel($user, 4, fn (Wardrobe $w, User $u) => $w->buy($u, self::HAT, $new));
        $this->assertCoins($user, $coins - 4000);
    }

    public function test_after_a_refund_two_new_purchases_at_the_same_moment_charge_once(): void
    {
        $user = $this->funded();
        $wardrobe = app(Wardrobe::class);
        $wardrobe->buy($user, self::HAT);
        $wardrobe->undo($user, self::HAT);
        $offer = $wardrobe->offer($user, Cosmetic::findOrFail(self::HAT));

        $this->inParallel($user, 2, fn (Wardrobe $w, User $u) => $w->buy($u, self::HAT, $offer));

        $this->assertCoins($user, 6000);
        $this->assertSame(2, CosmeticEntitlement::where('user_id', $user->id)->sole()->purchase_count);
    }

    public function test_wearing_and_refunding_at_the_same_time_never_gives_both(): void
    {
        $user = $this->funded();
        $wardrobe = app(Wardrobe::class);
        $wardrobe->buy($user, self::HAT);

        $this->inParallel($user, 6, fn (Wardrobe $w, User $u) => getmypid() % 2 === 0 ? $w->equip($u, 'hat', self::HAT) : $w->undo($u, self::HAT, 1));

        $isWorn = $wardrobe->loadout($user) !== [];
        $this->assertSame($isWorn, $wardrobe->owned($user)->isNotEmpty());
        $this->assertCoins($user, $isWorn ? 6000 : 10000);
    }
}
