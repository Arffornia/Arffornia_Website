<?php

namespace App\Services;

use App\Jobs\CopyProblemReportToGitHub;
use App\Models\ProblemReport;
use App\Models\User;
use App\Support\LogRedactor;
use Illuminate\Support\Facades\RateLimiter;

class ProblemReportService
{
    private const HOUR = 3600;

    private const DAY = 86400;

    public function findByReportUuid(string $reportUuid): ?ProblemReport
    {
        return ProblemReport::where('report_uuid', $reportUuid)->first();
    }

    /** Seconds before this player may report again, or null when this report is allowed. Counts the attempt. */
    public function secondsUntilAllowed(string $playerUuid): ?int
    {
        foreach (['hour' => self::HOUR, 'day' => self::DAY] as $period => $seconds) {
            $key = "problem-report|{$period}|{$playerUuid}";
            if (RateLimiter::hit($key, $seconds) > (int) config("problem_reports.max_per_{$period}")) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        return null;
    }

    /**
     * @param  array{id: string, player_uuid: string, message: string, context?: array<string, mixed>, error_lines?: list<string>|null, screenshot?: string|null}  $data
     */
    public function store(array $data): ProblemReport
    {
        $errorLines = $data['error_lines'] ?? [];

        $report = ProblemReport::createOrFirst(['report_uuid' => $data['id']], [
            'user_id' => User::where('uuid', $data['player_uuid'])->value('id'),
            'player_uuid' => $data['player_uuid'],
            'message' => mb_substr(LogRedactor::redact($this->withoutControlCharacters($data['message'])), 0, 500),
            'context' => array_map(
                fn (mixed $value) => is_string($value) ? $this->withoutControlCharacters($value) : $value,
                array_filter($data['context'] ?? [], fn (mixed $value) => $value !== null),
            ),
            'error_lines' => $errorLines === [] ? null
                : LogRedactor::redact(implode("\n", array_map($this->withoutControlCharacters(...), $errorLines))),
            'screenshot' => $data['screenshot'] ?? null,
        ]);

        if ($report->wasRecentlyCreated) {
            // No queue worker runs in the cluster: the copy is made after the response is sent.
            CopyProblemReportToGitHub::dispatchAfterResponse($report->id);
        }

        return $report;
    }

    /** PostgreSQL refuses NUL bytes; the others have no place in one sentence or one log line. */
    private function withoutControlCharacters(string $text): string
    {
        return trim((string) preg_replace('/[^\P{C}\n\t]/u', '', $text));
    }
}
