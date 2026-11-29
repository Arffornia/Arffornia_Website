<?php

return [
    // Shown on the home page ("Season 5"); bump it when a new season starts.
    'season' => (int) env('SITE_SEASON', 5),

    'discord_url' => env('SITE_DISCORD_URL', 'https://discord.gg/CWH6w67'),
    'launcher_url' => env('SITE_LAUNCHER_URL', 'https://github.com/Arffornia/Arffornia_Launcher_V.5.2/releases/latest'),
    'map_url' => env('SITE_MAP_URL', 'https://map.arffornia.com/'),

    // Server List Ping target for the online count (host:port, usually the Velocity proxy). Empty: no count.
    'minecraft_status_address' => env('MINECRAFT_STATUS_ADDRESS'),

    // Home hero loops: public/images/hero/<key>.webp (animated) and <key>-still.webp (reduced motion).
    // Replace those files to update a loop; add a key here and in lang/{en,fr}/home.php hero.scenes for a new one.
    'hero_scenes' => ['kiln', 'beehive'],
];
