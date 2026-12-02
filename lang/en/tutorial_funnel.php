<?php

// Tutorial funnel page of the admin statistics (spec 023 Telemetry): /admin/tutorials.

return [
    'title' => 'Tutorial funnel',
    'lead' => 'Where players give up in a tutorial: one row per step, in the order they play them.',
    'empty_title' => 'No tutorial events yet',
    'empty' => 'The game server sends them once a player starts a tutorial.',
    'picker' => 'Tutorial and version',
    'version' => 'version :version',
    'started' => 'Started',
    'started_hint' => 'Players who began this version',
    'completed' => 'Completed',
    'completed_hint' => ':percent of those who started',
    'median_total' => 'Median total time',
    'median_total_hint' => 'From start to the last step',
    'skipped_tutorial' => 'Skipped the tutorial',
    'skipped_tutorial_hint' => 'Used "skip all" from the menu',
    'steps_title' => 'Players per step',
    'steps_hint' => 'A player is counted once per step. Quit means they left on that step and never finished.',
    'step' => 'Step',
    'reached' => 'Reached',
    'share' => 'Share of starters',
    'median_time' => 'Median time',
    'skip_rate' => 'Skipped',
    'quit' => 'Quit here',
    'retention' => 'These records are kept :days days, then deleted. They hold the step reached, the time per step and where the player quit, with the player id. Nothing about chat or positions.',
];
