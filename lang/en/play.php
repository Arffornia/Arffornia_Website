<?php

return [
    'eyebrow' => 'Getting started',
    'title' => 'How to play',
    'lead' => 'Arffornia is a modded Minecraft server. You build factories with friends, one stage at a time. You need a Minecraft Java account and a computer.',
    'footer' => 'How to play',
    'invite' => [
        'title' => 'Ask for an invitation',
        'text' => 'The server is in private beta: only invited players can join. If your invitation is already confirmed, skip this step. Otherwise, send your exact Minecraft name to the person who invites you, or on Discord. Wait for the answer before you press Play, or the server will turn you away.',
        'discord' => 'Open Discord',
    ],
    'download' => [
        'title' => 'Install the launcher',
        'text' => 'The launcher is the program that installs the game and all the mods for you. There is nothing else to download.',
        'windows' => 'Download for Windows',
        'linux_deb' => '.deb file',
        'linux_appimage' => 'AppImage file',
        'mac_arm' => 'Mac with Apple chip',
        'mac_intel' => 'Intel Mac',
    ],
    'windows' => [
        'title' => 'Windows',
        'why' => 'Windows shows a warning because the launcher is not signed yet. This is expected. Here is what to do:',
        'steps' => [
            'If your browser blocks the file, open the list of downloads and choose "Keep".',
            'Open the downloaded file.',
            'If a window says "Windows protected your PC", click "More info", then "Run anyway".',
        ],
    ],
    'linux' => [
        'title' => 'Linux',
        'deb' => 'Ubuntu, Debian or Linux Mint: take the .deb file and open it to install it.',
        'appimage' => 'Any other distribution: take the AppImage. In the properties of the file, allow it to run, then open it.',
    ],
    'mac' => [
        'title' => 'Mac',
        'text' => 'macOS blocks the first start too.',
        'link' => 'See the steps for Mac',
    ],
    'start' => [
        'title' => 'Join the server',
        'steps' => [
            'Open the launcher and sign in with the Microsoft account that owns Minecraft Java.',
            'Press Play. The first start downloads the game and the mods, so it takes a while.',
            'In the game menu, press Play. The tutorial then guides you.',
        ],
    ],
    'team' => [
        'title' => 'Play with a friend',
        'text' => 'Teams are made in game, not on the site. You both need to be online. A team shares one progression.',
        'steps' => [
            'The one who joins types /tutorial, clicks “Join a friend” and picks their friend in the list.',
            'Their friend gets a request on screen and clicks “Accept”.',
            'Already in another team? Leave it first with /ftbteams party leave.',
        ],
    ],
    'site' => [
        'title' => 'Follow your progression here',
        'guest' => 'Log in to the site with the same Microsoft account. Your Minecraft account is linked for you.',
        'linked' => 'Your Minecraft account :name is linked to the site. Your progression will show here once you have played.',
        'progression' => 'See the progression',
    ],
];
