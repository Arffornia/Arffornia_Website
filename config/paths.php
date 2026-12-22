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

    // XP of a quest per band (spec 027 Pacing); content:check refuses a quest outside its band.
    'band_xp' => ['early' => [25, 50], 'mid' => [75, 150], 'late' => [200, 400]],

    // A path kit may hold at most this share of what a milestone asks for (content:check, kit_delivery).
    'kit_delivery_share' => 0.01,

    // Defaults of the quest and kit drafts `content:draft` writes (resources/paths/drafts). A gated target whose
    // milestone is at late_from_stage or later is a late quest, an earlier gated one mid; an ungated delivery early.
    'drafts' => [
        'xp' => ['early' => 50, 'mid' => 150, 'late' => 400],
        'arffs' => ['early' => 30, 'mid' => 80, 'late' => 150],
        'late_from_stage' => 4,
        'per_band' => 8,
        // A delivery quest asks for the delivered count rounded down to a power of two, at most this.
        'max_target' => 256,
        // Convenience items a kit draft may propose: tools, pipes, cables and small storage (P3: never pace-changers).
        // Matched against the words of the id (create:fluid_pipe has pipe); kit_exclude drops variants and creative items.
        'kit_keywords' => ['wrench', 'goggles', 'pipe', 'cable', 'conduit', 'duct', 'backpack', 'pouch', 'drawer', 'crate', 'barrel', 'tank', 'knife', 'sickle', 'trowel', 'can', 'compass', 'bag', 'lantern', 'chest'],
        'kit_exclude' => ['creative', 'minecart', 'boat', 'contraption', 'placeable', 'netherite', 'white', 'orange', 'magenta', 'light', 'yellow', 'lime', 'pink', 'gray', 'cyan', 'purple', 'blue', 'brown', 'green', 'red', 'black'],
        'kit_size' => 8,
    ],

    // Admin and event XP grants above this are refused.
    'admin_xp_max' => 5000,
];
