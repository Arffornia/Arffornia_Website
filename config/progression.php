<?php

return [
    /*
     * Data source of the progression graph viewer (/progression), spec 018 item 3:
     * - off: the pages answer 404 (default until the spec 017 snapshot and state endpoints exist)
     * - fixture: the 31 Jul 2026 tree with ELK layout and a demo player state, from public/progression-fixture
     * - api: the published snapshot (GET /api/progression/model) and the players' real state
     */
    'viewer' => env('PROGRESSION_VIEWER', 'off'),

    // Lifetime in seconds of the read-only tokens of the in-game viewer (GET /embed/progression).
    'embed_token_ttl' => (int) env('PROGRESSION_EMBED_TOKEN_TTL', 900),
];
