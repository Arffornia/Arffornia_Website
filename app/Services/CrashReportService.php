<?php

namespace App\Services;

use App\Jobs\PostCrashReportToDiscord;
use App\Models\CrashReport;
use App\Models\User;
use Illuminate\Support\Str;

class CrashReportService
{
    // A qualified Java throwable class, not inside a stack frame ("at a.b.FooError.run"), up to the end of its line.
    private const EXCEPTION_LINE = '/(?<![\w.$])(?<!at )(?:Caused by: )?(?:[a-z_$][\w$]*\.)+(?:[A-Z][\w$]*(?:Exception|Error)|Throwable)(?![\w.$])(?::[^\r\n]*)?/';

    /**
     * @param  array{environment: string, launcher_version?: string|null, exit_code?: int|null, comment?: string|null, crash_report?: string|null, latest_log?: string|null}  $data
     */
    public function store(User $user, array $data): CrashReport
    {
        // PostgreSQL text columns refuse NUL bytes, which a log cut mid-write can hold.
        foreach (['comment', 'crash_report', 'latest_log'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = str_replace("\0", '', $data[$field]);
            }
        }

        $report = CrashReport::create([
            'user_id' => $user->id,
            'environment' => $data['environment'],
            'launcher_version' => $data['launcher_version'] ?? null,
            'exit_code' => $data['exit_code'] ?? null,
            'comment' => $this->blankToNull($data['comment'] ?? null),
            'first_exception' => $this->firstExceptionLine($data['crash_report'] ?? null, $data['latest_log'] ?? null),
            'crash_report' => $data['crash_report'] ?? null,
            'latest_log' => $data['latest_log'] ?? null,
            'under_retention' => true,
        ]);

        // No queue worker runs in the cluster: the Discord call happens after the response is sent.
        PostCrashReportToDiscord::dispatchAfterResponse($report->id);

        return $report;
    }

    /**
     * The first Java exception of the crash report, else of the log, else the crash report's description.
     */
    public function firstExceptionLine(?string $crashReport, ?string $latestLog): ?string
    {
        foreach ([$crashReport, $latestLog] as $text) {
            if ($text !== null && preg_match(self::EXCEPTION_LINE, $text, $match)) {
                return Str::limit(trim($match[0]), 490);
            }
        }

        if ($crashReport !== null && preg_match('/^Description: (.+)$/m', $crashReport, $match)) {
            return Str::limit(trim($match[1]), 490);
        }

        return null;
    }

    private function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
