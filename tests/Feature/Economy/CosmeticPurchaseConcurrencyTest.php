<?php

namespace Tests\Feature\Economy;

use App\Cosmetics\CosmeticRefused;
use App\Cosmetics\Wardrobe;
use App\Economy\Wallet;
use App\Models\Cosmetic;
use App\Models\CosmeticEntitlement;
use App\Models\MoneyLedgerEntry;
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

    public function test_parallel_buys_and_undos_charge_and_refund_once(): void
    {
        Stage::factory()->create();
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        config(['shop.cosmetic_slots_shown_in_game' => ['hat']]);
        Cosmetic::whereKey(self::HAT)->update(['price' => 4000]);
        $user = User::factory()->create(['money' => 0]);
        app(Wallet::class)->credit($user, 10000, Wallet::REASON_START, 'start:concurrency');

        $this->inParallel($user, 4, fn (Wardrobe $w, User $u) => $w->buy($u, self::HAT));

        $this->assertSame(6000, (int) $user->fresh()->money);
        $this->assertSame(1, MoneyLedgerEntry::where('user_id', $user->id)->where('reason', 'cosmetic_buy')->count());

        $this->inParallel($user, 4, fn (Wardrobe $w, User $u) => $w->undo($u, self::HAT));

        $this->assertSame(10000, (int) $user->fresh()->money);
        $this->assertSame(10000, (int) MoneyLedgerEntry::where('user_id', $user->id)->sum('delta'));
        $this->assertNotNull(CosmeticEntitlement::where('user_id', $user->id)->value('revoked_at'));
    }
}
