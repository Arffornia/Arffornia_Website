<?php

// Error pages (resources/views/errors). Keep them short, friendly and family-safe.
return [
    'eyebrow' => 'Error :code',
    'home' => 'Back to home',
    'wiki' => 'Open the guide',
    'not_found' => [
        'title' => 'Lost in the caves',
        'text' => 'We searched every chunk and could not find this page. It may have moved, or the link has a typo.',
    ],
    'forbidden' => [
        'title' => 'This chest is locked',
        'text' => 'You need the right key to open this page. Log in with an account that has access, or head back home.',
    ],
    'page_expired' => [
        'title' => 'This page took a nap',
        'text' => 'It stayed open so long that your session expired. Reload the page and try again.',
    ],
    'too_many_requests' => [
        'title' => 'Your pickaxe is overheating',
        'text' => 'That was a lot of clicks in a short time. Take a breather and try again in a minute.',
    ],
    'server_error' => [
        'title' => 'A creeper got into the server room',
        'text' => 'Something broke on our side, not yours. Try again in a moment.',
    ],
    'unavailable' => [
        'title' => 'Building in progress',
        'text' => 'The site is down for maintenance while we place a few blocks. Come back in a few minutes.',
    ],
    'client' => [
        'title' => 'That did not work',
        'text' => 'This request could not be completed. Head back home and try again.',
    ],
    'server' => [
        'title' => 'The server tripped over a block',
        'text' => 'Something went wrong on our side. Try again in a moment.',
    ],
];
