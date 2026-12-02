<?php

return [
    // Spec 023 D7: how long each player's funnel events are kept, then deleted by `tutorials:prune-events`.
    'telemetry_retention_days' => (int) env('TUTORIAL_TELEMETRY_RETENTION_DAYS', 365),
];
