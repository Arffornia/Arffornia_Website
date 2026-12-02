<?php

namespace App\Providers;

use App\Rewards\CrateCatalog;
use Arffornia\MinecraftOauth\MinecraftOauth;
use GuzzleHttp\Client;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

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

        $this->configureRateLimiting();
    }

    /**
     * Named rate limiters for sensitive endpoints. Limits come from config/ratelimit.php.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('auth-token', function (Request $request) {
            return Limit::perMinute(config('ratelimit.auth_token'))->by('auth-token|' . $request->ip());
        });

        RateLimiter::for('session-token', function (Request $request) {
            return Limit::perMinute(config('ratelimit.session_token'))
                ->by('session-token|' . ($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });

        RateLimiter::for('shop-buy', function (Request $request) {
            return Limit::perMinute(config('ratelimit.shop_buy'))
                ->by('shop-buy|' . ($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });

        RateLimiter::for('vote-verify', function (Request $request) {
            return Limit::perMinute(config('ratelimit.vote_verify'))
                ->by('vote-verify|' . ($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });

        RateLimiter::for('progression-embed', function (Request $request) {
            return Limit::perMinute(config('ratelimit.progression_embed'))->by('progression-embed|' . $request->ip());
        });

        RateLimiter::for('crash-report', function (Request $request) {
            return Limit::perHour(config('ratelimit.crash_report'))
                ->by('crash-report|' . ($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });

        RateLimiter::for('recipe-datapack', function (Request $request) {
            return Limit::perMinute(config('ratelimit.recipe_datapack'))->by('recipe-datapack|' . $request->ip());
        });
    }
}
