<?php

return [
    // Shown on the home page ("Season 5"); bump it when a new season starts.
    'season' => (int) env('SITE_SEASON', 5),

    'discord_url' => env('SITE_DISCORD_URL', 'https://discord.gg/CWH6w67'),
    'launcher_url' => env('SITE_LAUNCHER_URL', 'https://github.com/Arffornia/Arffornia_Launcher_V.5.2/releases/latest'),
    'launcher_release_api' => 'https://api.github.com/repos/Arffornia/Arffornia_Launcher_V.5.2/releases/latest',
    // Only invited players can join: the play page says so and the vote stays closed. Turn it off at the public opening.
    'private_beta' => (bool) env('SITE_PRIVATE_BETA', true),
    // The pack the launcher installs, by its folder name in Arffornia_Provisioning: 'demo-launcher' (small pack of the
    // beta) or 'launcher' (full pack). Every mod count and list of the site follows it; keep it equal to the
    // 'production' entry of config/packs.json there.
    'pack' => env('SITE_PACK', 'demo-launcher'),
    'map_url' => env('SITE_MAP_URL', 'https://map.arffornia.com/'),

    // Server List Ping target for the online count (host:port, usually the Velocity proxy). Empty: no count.
    'minecraft_status_address' => env('MINECRAFT_STATUS_ADDRESS'),

    // Home hero loops, built by Arffornia_Assets tools/scenes/assembly-line ('line') and
    // tools/scenes/website-hero (the others): public/images/hero/<key>/<layout>-<width>
    // .webm (AV1), .mp4 (H.264) and .webp (still: poster and reduced motion). 'wide' (2.4:1) sits behind the desktop
    // copy, 'tall' (13:10) above the mobile copy; the widths are the sizes on disk. Add a key here and in
    // lang/{en,fr}/home.php hero.scenes for a new scene.
    // Each scene has a night loop (dark theme) in <key>/ and a day loop (light theme) in <key>/day/, same names. The
    // version is added to every hero URL: bump it when the files change, so browsers drop the old loop.
    'hero_scenes' => ['line', 'beehive', 'kiln'],
    'hero_version' => '5b',
    'hero_widths' => ['wide' => [1920, 2560, 3840], 'tall' => [832, 1248]],
];
