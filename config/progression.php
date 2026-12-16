<?php

return [
    /*
     * Data source of the progression graph viewer (/progression), spec 018 item 3:
     * - api: the published snapshot (GET /api/progression/model) and the players' real state
     * - fixture: the 31 Jul 2026 tree with ELK layout and a demo player state, from public/progression-fixture (E2E)
     */
    'source' => env('PROGRESSION_SOURCE', 'api') === 'fixture' ? 'fixture' : 'api',

    // Lifetime in seconds of the read-only tokens of the in-game viewer (GET /embed/progression).
    'embed_token_ttl' => (int) env('PROGRESSION_EMBED_TOKEN_TTL', 900),

    // POST /api/progression/reset wipes a whole progression and the player's paths: on for staging only, never in production.
    'allow_reset' => filter_var(env('PROGRESSION_ALLOW_RESET', false), FILTER_VALIDATE_BOOLEAN),
];
