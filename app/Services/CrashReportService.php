<?php

namespace App\Services;

use App\Jobs\PostCrashReportToDiscord;
use App\Models\CrashReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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

        $report = DB::transaction(function () use ($user, $data) {
            $report = $this->create($user, $data);
            $this->keepNewest(CrashReport::deletable()->where('user_id', $user->id), (int) config('crash_reports.max_per_account'));
            $this->keepNewest(CrashReport::deletable(), (int) config('crash_reports.max_total'));

            return $report;
        });

        // No queue worker runs in the cluster: the Discord call happens after the response is sent.
        PostCrashReportToDiscord::dispatchAfterResponse($report->id);

        return $report;
    }

    /** @param array<string, mixed> $data */
    private function create(User $user, array $data): CrashReport
    {
        return CrashReport::create([
            'user_id' => $user->id,
            'environment' => $data['environment'],
            'launcher_version' => $data['launcher_version'] ?? null,
            'exit_code' => $data['exit_code'] ?? null,
            'comment' => $this->blankToNull($data['comment'] ?? null),
            'first_exception' => $this->firstExceptionLine($data['crash_report'] ?? null, $data['latest_log'] ?? null),
            'crash_report' => $this->head($data['crash_report'] ?? null),
            'latest_log' => $this->tail($data['latest_log'] ?? null),
            'under_retention' => true,
        ]);
    }

    /** @param Builder<CrashReport> $reports */
    private function keepNewest(Builder $reports, int $count): void
    {
        $oldestKept = (clone $reports)->orderByDesc('id')->skip(max(1, $count) - 1)->value('id');
        if ($oldestKept !== null) {
            $reports->where('id', '<', $oldestKept)->delete();
        }
    }

    private function head(?string $text): ?string
    {
        return $text === null ? null : mb_strcut($text, 0, $this->maxTextBytes(), 'UTF-8');
    }

    /** A log says what went wrong at its end. */
    private function tail(?string $text): ?string
    {
        $max = $this->maxTextBytes();

        // The cut can fall inside a character: what is left of it goes too.
        return $text === null || strlen($text) <= $max ? $text : ltrim(substr($text, -$max), "\x80..\xBF");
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

    private function maxTextBytes(): int
    {
        return max(1, (int) config('crash_reports.max_text_bytes'));
    }

    private function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
