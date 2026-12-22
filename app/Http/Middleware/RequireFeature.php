<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `feature:<config key>`: the route does not exist while `<config key>.enabled` is off. */
class RequireFeature
{
    public const CODE = 'feature_off';

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (config("{$feature}.enabled")) {
            return $next($request);
        }
        if ($request->is('api/*')) {
            return response()->json(['message' => __('api.feature_off'), 'code' => self::CODE], Response::HTTP_NOT_FOUND);
        }

        abort(Response::HTTP_NOT_FOUND);
    }
}
