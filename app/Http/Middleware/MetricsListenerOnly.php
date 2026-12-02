<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// The internal nginx listener sets METRICS_LISTENER as a FastCGI parameter. A client cannot forge it:
// request headers only reach PHP as HTTP_* server variables.
class MetricsListenerOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->server('METRICS_LISTENER') === '1', 404);

        return $next($request);
    }
}
