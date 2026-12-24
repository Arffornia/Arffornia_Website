<?php

// Player FAQ (/faq). Each entry has an id (the URL anchor), a question and an answer made of
// paragraphs, optional numbered steps and optional notes. Keep lang/fr/faq.php in the same shape.

return [
    'title' => 'FAQ',
    'footer' => 'FAQ',
    'entries' => [
        [
            'id' => 'badges',
            'question' => 'How do I earn badges?',
            'paragraphs' => [
                'Achievements mark what you do on Arffornia: finishing the tutorial, delivering goals, forming multiblocks, keeping a streak, voting, and a few surprises. Each one you earn shows as a badge on your profile page and adds points to your achievement score: bronze 1, silver 3, gold 10, diamond 25.',
                'In game, a toast and a small firework celebrate each badge, and the Achievements screen (/achievements, or the button in the pause menu) lists them all with your progress. The full list is on the Badges page of the site (/badges). Badges are only earned by playing: they are never sold.',
                'You can hide your badges from your profile: your wall then shows only to you, and you leave the scoreboard.',
            ],
        ],
        [
            'id' => 'mac',
            'question' => 'Can I play on a Mac?',
            'paragraphs' => [
                'Yes. The launcher runs on macOS 12 Monterey or later, on Apple Silicon (M1 and later) and on Intel Macs. It installs Java and the modpack for you.',
            ],
            'steps' => [
                'Check your chip: Apple menu > About This Mac. "Chip: Apple M…" means Apple Silicon; "Processor: Intel" means Intel.',
                'Download the matching file from the launcher releases (https://github.com/Arffornia/Arffornia_Launcher_V.5.2/releases): the "arm64" .dmg for Apple Silicon, the other .dmg for Intel.',
                'Open the .dmg and drag Arffornia into Applications.',
                'First launch: open Arffornia. macOS says it cannot check the app, because Arffornia is free and not notarized by Apple. Click Done.',
                'Open System Settings > Privacy & Security, scroll down to "Arffornia was blocked", click Open Anyway and confirm with your password. You only do this once per launcher version.',
                'Sign in with Microsoft and press Play. The first start downloads Java 21 for your Mac and the mods, so it takes a while.',
            ],
            'notes' => [
                'Memory: the launcher gives the game 6 GB, which you can change in its Settings. A Mac with 16 GB of memory or more is recommended; with 8 GB, close other apps.',
                'Updates: on macOS the launcher cannot update itself yet. When a new version is announced, download it again and replace the app in Applications. Your settings and worlds are kept in ~/Library/Application Support/Arffornia.',
                'Shaders: Complementary and BSL work. Voxel and ray-tracing packs need graphics features that macOS does not have.',
                'Problem? Send the file ~/Library/Application Support/Arffornia/.Arffornia_V.5.2/launcher_log.txt in the Discord support channel.',
            ],
        ],
    ],
    'eyebrow' => 'Help',
    'lead' => 'Quick answers to what new players ask most.',
];
