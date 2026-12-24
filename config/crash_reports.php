<?php

return [
    // Reports and their log files are deleted after this many days by `crash-reports:prune`.
    'retention_days' => (int) env('CRASH_REPORT_RETENTION_DAYS', 90),

    // Storing a report deletes the oldest ones over these counts: of the same account, then of everyone.
    'max_per_account' => (int) env('CRASH_REPORT_MAX_PER_ACCOUNT', 20),
    'max_total' => (int) env('CRASH_REPORT_MAX_TOTAL', 500),

    // Each text is cut to this size before it is stored: a crash file loses its end, a log its start.
    'max_text_bytes' => (int) env('CRASH_REPORT_MAX_TEXT_BYTES', 1_048_576),

    // Also deletes the rows stored before the retention rule existed: it cannot be undone.
    'prune_older_rows' => filter_var(env('CRASH_REPORT_PRUNE_OLDER_ROWS', true), FILTER_VALIDATE_BOOL),
];
