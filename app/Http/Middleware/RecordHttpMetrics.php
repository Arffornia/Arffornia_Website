<?php

namespace App\Http\Middleware;

use App\Metrics\HttpMetrics;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class RecordHttpMetrics
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('metrics_started_at', microtime(true));

        return $next($request);
    }

    // Runs after the response is sent, so a slow metrics write never delays a player.
    public function terminate(Request $request, Response $response): void
    {
        $startedAt = $request->attributes->get('metrics_started_at');
        $routeUri = $request->route()?->uri();
        if (! config('metrics.enabled') || $startedAt === null || $routeUri === '_internal/metrics') {
            return;
        }

        try {
            HttpMetrics::record(
                HttpMetrics::groupFor($routeUri),
                $response->getStatusCode(),
                microtime(true) - $startedAt,
            );
        } catch (\Throwable $e) {
            Log::warning('metrics: could not record request', ['error' => $e->getMessage()]);
        }
    }
}
