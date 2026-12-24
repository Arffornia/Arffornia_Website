<?php

namespace App\Jobs;

use App\Models\CrashReport;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PostCrashReportToDiscord
{
    use Dispatchable;

    private const COLOR = 0xE8590C;

    public function __construct(public int $crashReportId) {}

    public function handle(): void
    {
        $webhook = (string) config('services.discord.crash_webhook');
        if ($webhook === '') {
            return;
        }

        $report = CrashReport::with('user')->find($this->crashReportId);
        if (! $report) {
            return;
        }

        try {
            $response = Http::timeout(5)->post($webhook, $this->payload($report));
        } catch (Throwable $e) {
            // The exception message may contain the webhook URL: log only its class.
            Log::warning('crash_report.discord_failed', ['id' => $report->id, 'error' => $e::class]);

            return;
        }

        if ($response->successful()) {
            $report->forceFill(['notified_at' => now()])->save();
            Log::info('crash_report.discord_posted', ['id' => $report->id]);
        } else {
            Log::warning('crash_report.discord_failed', ['id' => $report->id, 'status' => $response->status()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(CrashReport $report): array
    {
        $environment = config('app.env') === $report->environment
            ? $report->environment
            : config('app.env').' / '.$report->environment;

        $fields = [
            ['name' => 'Environment', 'value' => $environment, 'inline' => true],
            ['name' => 'Player', 'value' => $report->user->name ?? '?', 'inline' => true],
            ['name' => 'Launcher', 'value' => $report->launcher_version ? $this->code($report->launcher_version) : '?', 'inline' => true],
            ['name' => 'Exception', 'value' => $this->code($report->first_exception ?? 'none found')],
        ];
        if ($report->comment) {
            $fields[] = ['name' => 'Comment', 'value' => $this->codeBlock($report->comment)];
        }

        return [
            // Player text must never ping anyone.
            'allowed_mentions' => ['parse' => []],
            'embeds' => [[
                'title' => 'Crash report #'.$report->id,
                'url' => route('admin.crash-reports.show', $report),
                'color' => self::COLOR,
                'fields' => $fields,
                'timestamp' => $report->created_at?->toIso8601String(),
            ]],
        ];
    }

    private function code(string $text): string
    {
        return '`'.$this->withoutBackticks((string) preg_replace('/\s+/u', ' ', $text)).'`';
    }

    private function codeBlock(string $text): string
    {
        return "```\n".$this->withoutBackticks($text)."\n```";
    }

    private function withoutBackticks(string $text): string
    {
        return Str::limit(str_replace('`', "'", $text), 1000);
    }
}
