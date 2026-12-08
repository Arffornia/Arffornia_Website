<?php

// Arffs (spec 027). Start values, tuned with spec 008's metrics. The starting balance is `shop.starting_money`.
return [
    // What the game server may credit through POST /api/players/{uuid}/wallet/earn. Amounts come from here, never
    // from the caller: the caller only reports what happened.
    'earn' => [
        // Once per day (reward time zone, `rewards.streak.timezone`); the mod calls it after 10 minutes played.
        'login' => (int) env('ECONOMY_LOGIN_ARFFS', 50),

        // Market bin at the Station: 1 Arff per `items_per_arff` items delivered, at most `daily_cap` a day.
        'market' => [
            'items_per_arff' => 8,
            'daily_cap' => (int) env('ECONOMY_MARKET_DAILY_CAP', 300),
            'max_items_per_call' => 10_000,
        ],
    ],

    // Admin grants above this need a second look: refused by the API.
    'admin_grant_max' => 100_000,

    // Ledger rows returned by GET /api/players/{uuid}/wallet.
    'history_size' => 20,
];
