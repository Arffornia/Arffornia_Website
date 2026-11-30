<?php

// Achievements and badges (spec 024). Balance values live here so they change without a release.
return [
    // Points per unlocked level, by tier (D2). Rarity never changes the score.
    'points' => [
        'bronze' => (int) env('ACHIEVEMENTS_POINTS_BRONZE', 1),
        'silver' => (int) env('ACHIEVEMENTS_POINTS_SILVER', 3),
        'gold' => (int) env('ACHIEVEMENTS_POINTS_GOLD', 10),
        'diamond' => (int) env('ACHIEVEMENTS_POINTS_DIAMOND', 25),
    ],

    // Rarity shares are noise under this many eligible players (D9): the wall shows the tier only.
    'rarity_min_eligible' => (int) env('ACHIEVEMENTS_RARITY_MIN_ELIGIBLE', 30),
    // Eligible: at least this much play in the window.
    'eligible_seconds' => 3600,
    'eligible_days' => 90,

    // The outbox may deliver a game unlock late: an event time up to this many hours after a window still counts.
    'window_grace_hours' => 24,

    // More game unlocks than this for one player in a minute (outside backfill) pauses that player's unlocks.
    'burst_per_minute' => 20,

    // Crate keys a single player can get from the whole catalogue (D3).
    'key_budget' => 15,

    'showcase_size' => 3,

    // Public catalogue and scoreboard pages.
    'scoreboard_page' => 50,
];
