<?php

// Guide wiki (spec 021): a synced copy of the Arffornia_Mods guide pages, see scripts/wiki-sync.sh.
return [
    'path' => resource_path('wiki'),
    'icon_base' => '/icons/128',
    // GuideME language folder of each website locale; English is the default folder.
    'locale_folders' => ['fr' => '_fr_fr'],
];
