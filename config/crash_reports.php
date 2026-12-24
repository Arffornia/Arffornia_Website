<?php

return [
    // Reports and their log files are deleted after this many days by `crash-reports:prune`.
    'retention_days' => (int) env('CRASH_REPORT_RETENTION_DAYS', 90),

    // Also deletes the rows stored before the retention rule existed: it cannot be undone.
    'prune_older_rows' => filter_var(env('CRASH_REPORT_PRUNE_OLDER_ROWS', true), FILTER_VALIDATE_BOOL),
];
