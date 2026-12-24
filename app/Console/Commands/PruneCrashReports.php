<?php

namespace App\Console\Commands;

use App\Models\CrashReport;
use Illuminate\Console\Command;

class PruneCrashReports extends Command
{
    protected $signature = 'crash-reports:prune';

    protected $description = 'Deletes launcher crash reports and their log files older than the configured retention period.';

    public function handle(): int
    {
        $days = (int) config('crash_reports.retention_days');
        if ($days < 1) {
            $this->error('crash_reports.retention_days must be at least 1.');

            return self::FAILURE;
        }

        $expired = CrashReport::where('created_at', '<', now()->subDays($days));
        if (! config('crash_reports.prune_older_rows')) {
            $expired->where('under_retention', true);
        }
        $deleted = $expired->delete();

        $this->info("Deleted {$deleted} crash report(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
