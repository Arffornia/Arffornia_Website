<?php

namespace App\Providers;

use App\Content\PackVisibility;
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

        $this->app->singleton(PackVisibility::class, fn () => PackVisibility::ofShippedPacks());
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
                $caller instanceof ServiceAccount => $this->gameServerLimits($request, $caller),
                $caller !== null => Limit::perMinute(config('ratelimit.api'))->by('api|user|'.$caller->getAuthIdentifier()),
                default => $this->anonymousLimits($request),
            };
        });

        RateLimiter::for('target-change', function (Request $request) {
            $player = $request->input('player_uuid');

            return Limit::perMinute(config('ratelimit.target_change'))
                ->by('target-change|'.(is_string($player) ? $this->withoutDashes($player) : $request->ip()));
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

        RateLimiter::for('wardrobe', function (Request $request) {
            return Limit::perMinute(config('ratelimit.wardrobe'))
                ->by('wardrobe|'.($request->user()?->getAuthIdentifier() ?: $request->ip()));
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

    /**
     * Reads never use up what deliveries, quests and rewards need, nor reads about one player what the others need.
     *
     * @return list<Limit>
     */
    private function gameServerLimits(Request $request, ServiceAccount $gameServer): array
    {
        $key = 'api|service|'.$gameServer->id;
        $all = Limit::perMinute(config('ratelimit.api_service'));
        if (! $request->isMethodSafe()) {
            return [$all->by($key.'|write')];
        }
        $subject = $this->readSubject($request);

        return [
            ...($subject === null ? [] : [Limit::perMinute(config('ratelimit.api_service_subject'))->by($key.'|'.$subject)]),
            $all->by($key.'|read'),
        ];
    }

    /**
     * Several players can share one IP: each player, progression or milestone read has its own count, under a common ceiling.
     *
     * @return list<Limit>
     */
    private function anonymousLimits(Request $request): array
    {
        $key = 'api|ip|'.$request->ip();
        $subject = $request->isMethodSafe() ? $this->readSubject($request) : null;
        if ($subject === null) {
            return [Limit::perMinute(config('ratelimit.api'))->by($key)];
        }

        return [
            Limit::perMinute(config('ratelimit.api'))->by($key.'|'.$subject),
            Limit::perMinute(config('ratelimit.api_subject_reads'))->by($key.'|subjects'),
        ];
    }

    /** The one player, progression or milestone the route is about. */
    private function readSubject(Request $request): ?string
    {
        foreach (['playerUuid', 'uuid', 'progression', 'milestone'] as $parameter) {
            $value = $request->route($parameter);
            if (is_string($value)) {
                return $parameter.'|'.$this->withoutDashes($value);
            }
        }

        return null;
    }

    private function withoutDashes(string $uuid): string
    {
        return strtolower(str_replace('-', '', $uuid));
    }
}
