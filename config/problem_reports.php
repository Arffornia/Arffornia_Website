<?php

return [
    // Reports and their screenshots are deleted after this many days by `problem-reports:prune`.
    'retention_days' => (int) env('PROBLEM_REPORT_RETENTION_DAYS', 90),

    // Per player. The caller is always the game server, so a route throttle would count every player together.
    'max_per_hour' => (int) env('PROBLEM_REPORT_MAX_PER_HOUR', 5),
    'max_per_day' => (int) env('PROBLEM_REPORT_MAX_PER_DAY', 15),

    // Decoded size. Base64 adds a third.
    'max_screenshot_bytes' => 512 * 1024,

    // Optional copy as an issue of a PRIVATE repository, without player name, position or screenshot.
    // Off unless both are set. The token needs only "Issues: write" on that repository.
    'github' => [
        'repository' => env('PROBLEM_REPORT_GITHUB_REPOSITORY', ''),
        'token' => env('PROBLEM_REPORT_GITHUB_TOKEN', ''),
    ],
];
