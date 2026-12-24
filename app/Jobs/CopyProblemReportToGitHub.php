<?php

namespace App\Jobs;

use App\Models\ProblemReport;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Optional copy of a problem report as an issue of a private repository, without personal data. */
class CopyProblemReportToGitHub
{
    use Dispatchable;

    private const COPIED_CONTEXT = [
        'dimension', 'held_item', 'target_block', 'machine_state', 'goal',
        'server_mod_version', 'client_mod_version', 'launcher_version',
    ];

    public function __construct(public int $problemReportId) {}

    public function handle(): void
    {
        $repository = (string) config('problem_reports.github.repository');
        $token = (string) config('problem_reports.github.token');
        if ($repository === '' || $token === '') {
            return;
        }

        $report = ProblemReport::find($this->problemReportId);
        if (! $report) {
            return;
        }

        try {
            // Asked every time: a repository can be made public after it was configured.
            if ($this->github($token)->get("/repos/{$repository}")->json('private') !== true) {
                Log::warning('problem_report.github_refused', ['id' => $report->id, 'reason' => 'repository is not private or not readable']);

                return;
            }
            $response = $this->github($token)->post("/repos/{$repository}/issues", $this->payload($report));
        } catch (Throwable $e) {
            Log::warning('problem_report.github_failed', ['id' => $report->id, 'error' => $e::class]);

            return;
        }

        if ($response->failed()) {
            Log::warning('problem_report.github_failed', ['id' => $report->id, 'status' => $response->status()]);
        }
    }

    /** @return array{title: string, body: string} */
    public function payload(ProblemReport $report): array
    {
        $lines = ['Player text, untrusted:', '', $report->message, ''];
        foreach (self::COPIED_CONTEXT as $key) {
            if (isset($report->context[$key])) {
                $lines[] = "{$key}: {$report->context[$key]}";
            }
        }

        // An indented block cannot be closed by its own content, so no player text becomes a mention or a link.
        $block = '    '.preg_replace('/\R/u', "\n    ", implode("\n", $lines));

        return [
            'title' => "Problem report #{$report->id}",
            'body' => Str::limit($block, 4000)."\n\n".route('admin.problem-reports.show', $report),
        ];
    }

    private function github(string $token): PendingRequest
    {
        return Http::baseUrl('https://api.github.com')->withToken($token)->accept('application/vnd.github+json')->timeout(5);
    }
}
