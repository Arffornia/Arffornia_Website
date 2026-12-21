<?php

namespace Tests\Feature;

use App\Models\ServiceAccount;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Small limits keep the tests fast; the mechanism is the same as in production.
        config([
            'ratelimit.auth_token' => 3,
            'ratelimit.session_token' => 3,
            'ratelimit.shop_buy' => 2,
            'ratelimit.vote_verify' => 2,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    private function user(): User
    {
        Stage::factory()->create();

        return User::factory()->create(['money' => 0]);
    }

    private function gameServer(): ServiceAccount
    {
        return ServiceAccount::factory()->create();
    }

    private function assertLimitedAfter(int $allowed, callable $request): void
    {
        for ($i = 0; $i < $allowed; $i++) {
            $this->assertNotSame(429, $request()->getStatusCode(), 'request #'.($i + 1).' should not be limited');
        }

        $request()->assertStatus(429);
    }

    public function test_service_token_endpoint_is_limited_per_ip(): void
    {
        $this->assertLimitedAfter(3, fn () => $this->postJson('/api/auth/token/svc', [
            'client_id' => '00000000-0000-0000-0000-000000000000',
            'client_secret' => 'wrong',
        ]));
    }

    public function test_microsoft_token_endpoint_is_limited_per_ip(): void
    {
        // An empty body fails validation (422) before any outbound call.
        $this->assertLimitedAfter(3, fn () => $this->postJson('/api/auth/token/ms', []));
    }

    public function test_token_endpoints_share_the_per_ip_budget_but_not_across_ips(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/auth/token/ms', [])->assertStatus(422);
        }
        $this->postJson('/api/auth/token/svc', [])->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->postJson('/api/auth/token/svc', [])
            ->assertStatus(422);
    }

    public function test_session_token_endpoint_is_limited_per_user(): void
    {
        Sanctum::actingAs($this->user(), ['user']);

        $this->assertLimitedAfter(3, fn () => $this->postJson('/api/auth/token/session'));
    }

    public function test_web_shop_buy_is_limited_per_user(): void
    {
        $user = $this->user();

        // Unknown item: 404, but the throttle still counts the attempt.
        $this->assertLimitedAfter(2, fn () => $this->actingAs($user)->postJson('/shop/buy/999'));
    }

    public function test_shop_buy_limit_is_per_user(): void
    {
        $first = $this->user();
        $second = User::factory()->create();

        for ($i = 0; $i < 2; $i++) {
            $this->actingAs($first)->postJson('/shop/buy/999');
        }
        $this->actingAs($first)->postJson('/shop/buy/999')->assertStatus(429);
        $this->actingAs($second)->postJson('/shop/buy/999')->assertStatus(404);
    }

    public function test_vote_verify_is_limited_per_user(): void
    {
        $user = $this->user();

        // Unknown site: 422 from the service, no outbound call.
        $this->assertLimitedAfter(2, fn () => $this->actingAs($user)->postJson('/vote/verify', ['site' => 'unknown']));
    }

    public function test_a_busy_game_server_is_not_limited_by_default(): void
    {
        Sanctum::actingAs($this->gameServer());
        $path = '/api/me/purchases';

        // About ten calls per player join, so ten players joining within a minute.
        for ($i = 0; $i < 100; $i++) {
            $this->assertNotSame(429, $this->getJson($path)->getStatusCode(), 'request #'.($i + 1));
        }
    }

    public function test_game_server_calls_have_their_own_limit(): void
    {
        config(['ratelimit.api' => 2, 'ratelimit.api_service' => 4]);
        $gameServer = $this->gameServer();
        $token = $gameServer->createToken('game-server')->plainTextToken;

        $this->assertLimitedAfter(4, fn () => $this->withToken($token)->getJson('/api/me/purchases'));
    }

    public function test_game_server_token_is_recognised_on_public_routes(): void
    {
        config(['ratelimit.api' => 2, 'ratelimit.api_service' => 4]);
        $token = $this->gameServer()->createToken('game-server')->plainTextToken;

        $this->assertLimitedAfter(4, fn () => $this->withToken($token)->getJson('/api/shop/newest/1'));
    }

    public function test_unknown_token_on_a_public_route_keeps_the_anonymous_limit(): void
    {
        config(['ratelimit.api' => 2, 'ratelimit.api_service' => 4]);

        $this->assertLimitedAfter(2, fn () => $this->withToken('1|unknown')->getJson('/api/shop/newest/1'));
    }

    public function test_player_token_on_a_public_route_counts_against_the_player_and_not_the_ip(): void
    {
        config(['ratelimit.api' => 2]);
        $token = $this->user()->createToken('launcher', ['user'])->plainTextToken;

        $this->assertLimitedAfter(2, fn () => $this->withToken($token)->getJson('/api/shop/newest/1'));

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson('/api/shop/newest/1')->assertOk();
    }

    public function test_token_sent_without_its_id_still_authenticates(): void
    {
        $token = $this->user()->createToken('launcher', ['user'])->plainTextToken;

        $this->withToken(explode('|', $token, 2)[1])->getJson('/api/me/purchases')->assertOk();
    }

    #[TestWith(['99999999999999999999|x'])]
    #[TestWith(['abc|x'])]
    #[TestWith(['1|'])]
    public function test_malformed_token_never_reaches_the_database(string $token): void
    {
        $lookups = 0;
        DB::listen(function ($query) use (&$lookups) {
            $lookups += str_contains($query->sql, 'personal_access_tokens') ? 1 : 0;
        });

        $this->withToken($token)->getJson('/api/shop/newest/1')->assertOk();
        $this->withToken($token)->getJson('/api/me/purchases')->assertUnauthorized();

        $this->assertSame(0, $lookups);
    }

    public function test_user_and_game_server_with_the_same_id_have_separate_limits(): void
    {
        config(['ratelimit.api' => 2, 'ratelimit.api_service' => 2]);
        $user = $this->user();
        $gameServer = $this->gameServer();
        $gameServer->forceFill(['id' => $user->id])->save();
        $path = '/api/me/purchases';

        Sanctum::actingAs($user);
        $this->assertLimitedAfter(2, fn () => $this->getJson($path));

        Sanctum::actingAs($gameServer);
        $this->assertNotSame(429, $this->getJson($path)->getStatusCode());
    }

    public function test_limits_have_safe_defaults(): void
    {
        $config = require base_path('config/ratelimit.php');

        foreach (['api', 'api_service', 'auth_token', 'session_token', 'shop_buy', 'vote_verify'] as $key) {
            $this->assertIsInt($config[$key]);
            $this->assertGreaterThan(0, $config[$key]);
        }
        $this->assertSame(60, $config['api']);
        $this->assertNotNull(RateLimiter::limiter('auth-token'));
        $this->assertNotNull(RateLimiter::limiter('shop-buy'));
        $this->assertNotNull(RateLimiter::limiter('vote-verify'));
        $this->assertNotNull(RateLimiter::limiter('session-token'));
    }
}
