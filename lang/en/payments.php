<?php

$currency = require __DIR__.'/currency.php';

return [
    'eyebrow' => 'Shop',
    'title' => ucfirst($currency['name']).' and supporter pack',
    'lead' => ucfirst($currency['name']).' buy cosmetics only. Every cosmetic can also be earned by playing: buying is a shortcut, never a gate.',
    'effort' => 'About :hours hours of quests (estimate)',
    'arffs' => ':arffs '.$currency['name'],
    'price' => ':price €',
    'vat_included' => 'VAT included',
    'buy' => 'Buy',
    'login' => 'Sign in to buy',
    'cap' => 'Spending is capped at :cap € per account and calendar month.',
    'waiver' => 'I ask for immediate delivery and I understand that I lose my right of withdrawal once the '.$currency['name'].' are delivered.',
    'supporter_note' => 'One-time purchase: the Supporter title, a gold name colour, the gold Station Hard Hat, the Capsule Pup in supporter colours (same ability as the free one), a decoration kit and 1,500 '.$currency['name'].'.',
    'history' => 'Your purchases',
    'history_empty' => 'No purchase yet.',
    'history_date' => 'Date',
    'history_product' => 'Product',
    'history_amount' => 'Amount',
    'history_status' => 'Status',
    'status' => [
        'paid' => 'Paid',
        'failed' => 'Failed',
        'refunded' => 'Refunded',
        'disputed' => 'Disputed',
        'review' => 'Being checked',
    ],
    'products' => [
        'arffs_small' => 'Small pack '.$currency['of_name'],
        'arffs_medium' => 'Medium pack '.$currency['of_name'],
        'arffs_large' => 'Large pack '.$currency['of_name'],
        'supporter' => 'Supporter pack',
    ],
    'refused' => [
        'disabled' => 'Sales are not open yet.',
        'unknown_product' => 'This product does not exist.',
        'waiver_required' => 'Tick the immediate delivery box to continue.',
        'no_minecraft_account' => 'Link your Minecraft account first.',
        'shop_locked' => 'Your shop is locked while a payment is disputed or your '.$currency['name'].' balance is negative.',
        'supporter_owned' => 'You already have the supporter pack.',
        'monthly_cap' => 'This purchase would go over the monthly spending cap.',
        'unavailable' => 'Payments are unavailable right now. Nothing was charged; try again later.',
    ],
    'toast' => [
        'paid' => 'Thank you! :arffs '.$currency['name'].' are on your account.',
        'pending' => 'Your payment is being confirmed. The '.$currency['name'].' will show up in a moment.',
    ],
];
