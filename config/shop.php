<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Starting money
    |--------------------------------------------------------------------------
    |
    | Balance given to a player when their account is created (first login or
    | first join on the game server). Defaults to 500 (economy spec).
    |
    */

    'starting_money' => (int) env('STARTING_MONEY', 500),

    // The cosmetics the game draws on screen, by key ('arffornia:hat/hard_hat'). Only these can be bought: a player never
    // pays for something nobody sees. One key at a time, not a whole slot: the mod has a model for some hats only
    // (Arffornia_Mods `Outfit.MODELLED`, pinned in OutfitContractTest). Empty until the game server turns them on; the
    // shop page has no Buy button for cosmetics before that, nor any page the 24 h undo: add both with the first key.
    'cosmetics_shown_in_game' => [],

    // Estimate behind "about 8 h of quests": an early quest pays 30, a mid one 80, a late one 150. Not measured yet.
    'quest_pay_per_hour' => 75,

    // OWNER ONLY: real figures, in euros a month. Nobody else fills them in and nothing is estimated. The shop page shows
    // the lines that have a figure once `month` is set (for example '2027-01'), and nothing at all before that.
    'money_report' => [
        'month' => null,
        'costs' => [
            'servers' => null,
            'electricity' => null,
            'domain' => null,
            'tools' => null,
        ],
        'received' => null,
    ],

];
