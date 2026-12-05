<?php

use App\Http\Controllers\MetricsController;
use App\Http\Middleware\CheckAllRole;
use App\Http\Middleware\CheckAnyRole;
use App\Http\Middleware\MetricsListenerOnly;
use App\Http\Middleware\RecordHttpMetrics;
use App\Http\Middleware\SetApiLocale;
use App\Http\Middleware\SetLocale;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            RateLimiter::for('api', function (Request $request) {
                return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
            });

            // Reached only through the internal nginx listener (METRICS_LISTENER), never the public one.
            Route::get('/_internal/metrics', MetricsController::class)
                ->middleware(MetricsListenerOnly::class);
        }
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(RecordHttpMetrics::class);

        $middleware->group('api', [
            EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            SetApiLocale::class,
            SubstituteBindings::class,
        ]);

        // Website locale (EN/FR). The `locale` cookie only holds "en" or "fr" (validated on read),
        // so it is not encrypted.
        $middleware->encryptCookies(except: ['locale']);
        $middleware->web(append: [
            SetLocale::class,
        ]);

        $middleware->alias(aliases: [
            'anyRole' => CheckAnyRole::class,
            'allRole' => CheckAllRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Error pages are also rendered where the `web` group never ran (unmatched URLs, maintenance mode) or
        // stopped before SetLocale (CSRF): pick the visitor's locale the same way. The cookie is not encrypted.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->attributes->has(SetLocale::RESOLVED)) {
                App::setLocale(SetLocale::resolve($request));
            }

            return null;
        });

        // Route-model binding misses: Laravel's default text names the model class and ignores the API locale.
        // The `message` key is kept so clients see the same JSON shape.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') && $e->getPrevious() instanceof ModelNotFoundException) {
                return response()->json(['message' => __('api.not_found')], 404);
            }
        });
    })->create();
