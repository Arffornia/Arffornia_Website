<?php

// Real-money purchases (spec 027, ADR 0018): Stripe Checkout on the website. Off unless PAYMENTS_ENABLED=true and the
// Stripe keys are set (from Vault, never in the repo). Staging uses test-mode keys; live keys only on production after
// the legal items of spec 027 are done.
return [
    'enabled' => filter_var(env('PAYMENTS_ENABLED', false), FILTER_VALIDATE_BOOL),

    'currency' => 'eur',

    // Spending cap per account and calendar month (Europe/Paris), counting paid, disputed and open sessions.
    'monthly_cap_cents' => (int) env('PAYMENTS_MONTHLY_CAP_CENTS', 5000),
    'cap_timezone' => 'Europe/Paris',

    // Checkout Sessions expire after this many minutes (Stripe's minimum is 30); an open session counts against the cap.
    'session_minutes' => 30,

    // Stripe product tax code sent with inline prices, required for Managed Payments; set it from the Stripe Dashboard.
    'tax_code' => env('STRIPE_TAX_CODE'),

    // What can be bought. `stripe_price` (a Price id, test or live) is optional: without it the Session carries an
    // inline price, VAT included. Names are in lang/{en,fr}/payments.php (`products.<key>`).
    'products' => [
        'arffs_small' => ['type' => 'currency_pack', 'price_cents' => 500, 'arffs' => 1200, 'stripe_price' => env('STRIPE_PRICE_ARFFS_SMALL')],
        'arffs_medium' => ['type' => 'currency_pack', 'price_cents' => 1000, 'arffs' => 2600, 'stripe_price' => env('STRIPE_PRICE_ARFFS_MEDIUM')],
        'arffs_large' => ['type' => 'currency_pack', 'price_cents' => 2000, 'arffs' => 5600, 'stripe_price' => env('STRIPE_PRICE_ARFFS_LARGE')],
        'supporter' => [
            'type' => 'supporter', 'price_cents' => 1500, 'arffs' => 1500, 'stripe_price' => env('STRIPE_PRICE_SUPPORTER'),
            'kit' => 'supporter',
            'cosmetics' => ['arffornia:title/supporter', 'arffornia:name_colour/supporter_gold', 'arffornia:hat/hard_hat_gold', 'arffornia:pet/capsule_pup_supporter'],
        ],
    ],
];
