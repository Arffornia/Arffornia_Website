<?php

// Orbital contract (spec 033, section 2): one shared delivery goal a week. Off until the owner accepts the spec: while
// it is off the API and the pages answer 404 and the scheduler opens nothing.
return [
    'enabled' => (bool) env('ORBITAL_CONTRACT_ENABLED', false),

    // Contracts open on Monday and the hold is lifted every evening, in this zone's wall time.
    'timezone' => 'Europe/Paris',
    'opens_at' => '18:00',
    'lifts_at' => '20:00',

    // A Monday missed for longer than this (site down, feature just turned on) waits for the next one.
    'opening_grace_hours' => 48,

    // Goal: crates per active player. Active means this much playtime over the last 7 (UTC) days, today included.
    'crates_per_player' => 5,
    'active_seconds' => 1800,
    'active_days' => 7,
    'min_players' => 3,
    'max_players' => 40,

    // Crates in one delivery call entry; a full inventory never holds more.
    'max_crates_per_delivery' => 64,

    'reward' => [
        'arffs' => 150,
        'decor_count' => 32,
        // Only for a player with an active path.
        'path_xp' => 100,
    ],
];
