<?php

return [
    // Counters live in the database so every pod and every restart adds to the same series.
    'enabled' => env('METRICS_ENABLED', true),

    'latency_buckets' => [0.05, 0.1, 0.25, 0.5, 1, 2.5, 5, 10],

    // A scheduler that has not beaten for this long is reported as stalled by the alert, not here.
    'scheduler_heartbeat_key' => 'metrics:scheduler-heartbeat',
];
