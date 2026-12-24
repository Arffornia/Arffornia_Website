<?php

/*
|--------------------------------------------------------------------------
| Rate limits
|--------------------------------------------------------------------------
|
| Requests per minute for the named limiters registered in
| App\Providers\AppServiceProvider. Authenticated requests are keyed by
| user or service account, anonymous ones by client IP (see TRUSTED_PROXIES behind a gateway).
|
*/

return [
    // Every /api route (per user, or per IP when anonymous)
    'api' => (int) env('RATE_LIMIT_API', 60),

    // Every /api route called with a service token (per service account). The game server makes about
    // ten calls per player join, so this leaves room for a whole server joining at once after a restart.
    'api_service' => (int) env('RATE_LIMIT_API_SERVICE', 1200),

    // POST /api/auth/token/ms and /api/auth/token/svc (anonymous, per IP)
    'auth_token' => (int) env('RATE_LIMIT_AUTH_TOKEN', 10),

    // POST /api/auth/token/session (per user, called on shop and stages page loads)
    'session_token' => (int) env('RATE_LIMIT_SESSION_TOKEN', 30),

    // POST /shop/buy/{item} (per user)
    'shop_buy' => (int) env('RATE_LIMIT_SHOP_BUY', 10),

    // POST /vote/verify (per user)
    'vote_verify' => (int) env('RATE_LIMIT_VOTE_VERIFY', 6),

    // GET /api/progression/datapack (anonymous, per IP; game servers poll it)
    'recipe_datapack' => (int) env('RATE_LIMIT_RECIPE_DATAPACK', 30),

    // GET /api/embed/progression/state (in-game viewer, per IP)
    'progression_embed' => (int) env('RATE_LIMIT_PROGRESSION_EMBED', 60),

    // POST /api/crash-reports (per user, per HOUR: a crash loop must not flood the Discord channel)
    'crash_report' => (int) env('RATE_LIMIT_CRASH_REPORT', 5),

    // The same reports, per user and per DAY
    'crash_report_daily' => (int) env('RATE_LIMIT_CRASH_REPORT_DAILY', 15),
];
