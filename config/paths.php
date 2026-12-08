<?php

// Player paths (spec 027). Path names, level names, kits and cosmetics are in resources/paths/paths.json.
return [
    // Total XP needed for each level; level 1 comes with the pick.
    'levels' => [1 => 0, 2 => 200, 3 => 600, 4 => 1400, 5 => 3000],

    // Rolling window between two path switches. The first pick is not a switch.
    'switch_cooldown_hours' => 24,

    // XP of the end of the tour, given once per account to the first path picked.
    'tutorial_xp' => 100,

    // Bounds of a quest's rewards in the catalogue (spec 027 XP sources); the seeder refuses anything outside.
    'quest_xp' => ['min' => 25, 'max' => 400],
    'quest_arffs' => ['min' => 0, 'max' => 150],

    // Admin and event XP grants above this are refused.
    'admin_xp_max' => 5000,
];
