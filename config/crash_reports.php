<?php

return [
    // Reports and their log files are deleted after this many days by `crash-reports:prune`.
    'retention_days' => (int) env('CRASH_REPORT_RETENTION_DAYS', 90),

    // Rows stored before the retention rule existed are only deleted once this is on: it cannot be undone.
    'prune_older_rows' => filter_var(env('CRASH_REPORT_PRUNE_OLDER_ROWS', false), FILTER_VALIDATE_BOOL),
];
