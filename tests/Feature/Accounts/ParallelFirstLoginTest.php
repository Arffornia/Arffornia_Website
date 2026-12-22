<?php

namespace Tests\Feature\Accounts;

use App\Economy\Wallet;
use App\Models\MoneyLedgerEntry;
use App\Models\Progression;
use App\Models\ServiceAccount;
use App\Models\Stage;
use App\Models\User;
use Arffornia\MinecraftOauth\MinecraftOauth;
use Arffornia\MinecraftOauth\MinecraftProfile;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Real parallel requests in forked processes, so Postgres only: sqlite :memory: is private to one process.
 *
 *   DB_CONNECTION=pgsql DB_HOST=... DB_DATABASE=... vendor/bin/phpunit --filter ParallelFirstLoginTest
 */
class ParallelFirstLoginTest extends TestCase
{
    use DatabaseMigrations;

    private const DASHED_UUID = '069a79f4-44e9-4726-a5be-fca90e38aaf5';

    private const UUID = '069a79f444e94726a5befca90e38aaf5';

    private const PROCESSES = 8;

    private string $gameServerToken;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs Postgres (DB_CONNECTION=pgsql).');
        }
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs the pcntl extension.');
        }
        Stage::factory()->create(['number' => 1]);
        $this->gameServerToken = ServiceAccount::factory()->create(['roles' => 'user_editor'])->createToken('test')->plainTextToken;
    }

    /** @return array<string, array{list<string>}> */
    public static function entryPoints(): array
    {
        return [
            'launcher logins' => [['launcher']],
            'game server joins' => [['game']],
            'launcher logins and game server joins' => [['launcher', 'game']],
        ];
    }

    /** @param list<string> $entryPoints */
    #[DataProvider('entryPoints')]
    public function test_parallel_first_logins_share_one_account(array $entryPoints): void
    {
        $statuses = $this->inParallel(fn (int $i) => $this->firstLogin($entryPoints[$i % count($entryPoints)]));

        $this->assertSame([], array_values(array_diff($statuses, [200, 201])), 'Every request succeeds.');
        $this->assertSame(1, User::where('uuid', self::UUID)->count());
        $this->assertSame(1, Progression::count(), 'No progression is left without an owner.');
        $this->assertSame(1, MoneyLedgerEntry::where('reason', Wallet::REASON_START)->count());
    }

    private function firstLogin(string $entryPoint): int
    {
        if ($entryPoint === 'game') {
            return $this->withToken($this->gameServerToken)
                ->postJson('/api/player/ensure-exists', ['uuid' => self::UUID, 'username' => 'Notch'])->status();
        }

        $oauth = Mockery::mock(MinecraftOauth::class);
        $oauth->shouldReceive('fetchProfileWithAccessToken')->andReturn(new MinecraftProfile([
            'id' => self::DASHED_UUID, 'name' => 'Notch', 'skins' => [], 'capes' => [],
        ]));
        $this->app->instance(MinecraftOauth::class, $oauth);

        return $this->postJson('/api/auth/token/ms', ['access_token' => 'token'])->status();
    }

    /**
     * @param  callable(int): int  $request
     * @return list<int>
     */
    private function inParallel(callable $request): array
    {
        $results = tempnam(sys_get_temp_dir(), 'first-login');
        // A forked child must not share the parent's connection.
        DB::disconnect();
        $startAt = microtime(true) + 0.5;

        $children = [];
        for ($i = 0; $i < self::PROCESSES; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    DB::reconnect();
                    DB::select('select 1');
                    time_sleep_until($startAt);
                    $status = $request($i);
                } catch (\Throwable) {
                    $status = 0;
                }
                file_put_contents($results, $status."\n", FILE_APPEND | LOCK_EX);
                // Leave the child without running PHPUnit shutdown handlers.
                posix_kill(getmypid(), SIGKILL);
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::reconnect();

        $statuses = array_map('intval', file($results, FILE_IGNORE_NEW_LINES));
        unlink($results);
        $this->assertCount(self::PROCESSES, $statuses);

        return $statuses;
    }
}
