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
            $key = $this->limitKey($period, $playerUuid);
            if (RateLimiter::hit($key, $seconds) > (int) config("problem_reports.max_per_{$period}")) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        return null;
    }

    /** The counters hold the player's UUID in the cache table. */
    public function forgetLimits(string $playerUuid): void
    {
        foreach (['hour', 'day'] as $period) {
            RateLimiter::clear($this->limitKey($period, $playerUuid));
        }
    }

    private function limitKey(string $period, string $playerUuid): string
    {
        return "problem-report|{$period}|{$playerUuid}";
    }

    /**
     * @param  array{id: string, player_uuid: string, message: string, context?: array<string, mixed>, error_lines?: list<string|null>|null, screenshot?: string|null}  $data
     */
    public function store(array $data): ProblemReport
    {
        // Laravel turns blank strings into null.
        $errorLines = array_filter($data['error_lines'] ?? [], fn (?string $line) => $line !== null);
        $context = array_map(
            fn (mixed $value) => is_string($value) ? $this->withoutControlCharacters($value) : $value,
            array_filter($data['context'] ?? [], fn (mixed $value) => $value !== null),
        );
        if (isset($context['machine_state'])) {
            $context['machine_state'] = mb_substr(LogRedactor::redact($context['machine_state']), 0, 500);
        }

        $report = ProblemReport::createOrFirst(['report_uuid' => $data['id']], [
            'user_id' => User::where('uuid', $data['player_uuid'])->value('id'),
            'player_uuid' => $data['player_uuid'],
            'message' => mb_substr(LogRedactor::redact($this->withoutControlCharacters($data['message'])), 0, 500),
            'context' => $context,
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

    /**
     * PostgreSQL refuses NUL bytes, and direction overrides can disguise a line. Not all of \p{C}: joined emoji and some
     * scripts need their invisible joiners.
     */
    private function withoutControlCharacters(string $text): string
    {
        return trim((string) preg_replace('/(?![\n\t])[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text));
    }
}
