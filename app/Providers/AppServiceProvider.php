<?php

namespace App\Providers;

use App\Models\ServiceAccount;
use App\Rewards\CrateCatalog;
use Arffornia\MinecraftOauth\MinecraftOauth;
use GuzzleHttp\Client;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Without timeouts a slow Microsoft or Xbox endpoint holds a PHP worker indefinitely.
        $this->app->bind(MinecraftOauth::class, fn () => new MinecraftOauth(new Client([
            'http_errors' => false,
            'connect_timeout' => 5,
            'timeout' => 10,
        ])));

        $this->app->singleton(CrateCatalog::class, fn () => new CrateCatalog(resource_path('crates/crates.json')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Replaces Sanctum's own format check, which lets through ids larger than bigint: PostgreSQL
        // refuses those, and a malformed token would answer 500 instead of 401.
        Sanctum::getAccessTokenFromRequestUsing(function (Request $request): string {
            $token = (string) $request->bearerToken();

            return ! str_contains($token, '|') || preg_match('/^\d{1,18}\|./', $token) === 1 ? $token : '';
        });

        $this->configureRateLimiting();
    }

    /**
     * Named rate limiters for sensitive endpoints. Limits come from config/ratelimit.php.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            // Public routes have no auth middleware, so the token is resolved here: one game server
            // speaks for every player on it and must not share an anonymous or per-player limit.
            $caller = $request->user() ?? $request->user('sanctum');

            return match (true) {
                $caller instanceof ServiceAccount => Limit::perMinute(config('ratelimit.api_service'))->by('api|service|'.$caller->id),
                $caller !== null => Limit::perMinute(config('ratelimit.api'))->by('api|user|'.$caller->getAuthIdentifier()),
                default => Limit::perMinute(config('ratelimit.api'))->by('api|ip|'.$request->ip()),
            };
        });

        RateLimiter::for('auth-token', function (Request $request) {
            return Limit::perMinute(config('ratelimit.auth_token'))->by('auth-token|'.$request->ip());
        });

        RateLimiter::for('session-token', function (Request $request) {
            return Limit::perMinute(config('ratelimit.session_token'))
                ->by('session-token|'.($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });

        RateLimiter::for('shop-buy', function (Request $request) {
            return Limit::perMinute(config('ratelimit.shop_buy'))
                ->by('shop-buy|'.($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });

        RateLimiter::for('vote-verify', function (Request $request) {
            return Limit::perMinute(config('ratelimit.vote_verify'))
                ->by('vote-verify|'.($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });

        RateLimiter::for('progression-embed', function (Request $request) {
            return Limit::perMinute(config('ratelimit.progression_embed'))->by('progression-embed|'.$request->ip());
        });

        RateLimiter::for('crash-report', function (Request $request) {
            $caller = $request->user()?->getAuthIdentifier() ?: $request->ip();

            return [
                Limit::perHour(config('ratelimit.crash_report'))->by('crash-report|'.$caller),
                Limit::perDay(config('ratelimit.crash_report_daily'))->by('crash-report-daily|'.$caller),
            ];
        });

        RateLimiter::for('recipe-datapack', function (Request $request) {
            return Limit::perMinute(config('ratelimit.recipe_datapack'))->by('recipe-datapack|'.$request->ip());
        });
    }
}
