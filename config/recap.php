<?php

// "While you were away" (spec 033, section 4). Off until the owner accepts the spec: the route answers 404.
return [
    'enabled' => filter_var(env('LOGIN_RECAP_ENABLED', false), FILTER_VALIDATE_BOOL),

    // Nothing is shown for a shorter absence.
    'min_hours' => 12,

    // A longer absence tells its last days only.
    'max_days' => 60,
];
