<?php

namespace App\Console\Commands;

use App\Models\ProblemReport;
use Illuminate\Console\Command;

class PruneProblemReports extends Command
{
    protected $signature = 'problem-reports:prune';

    protected $description = 'Deletes in-game problem reports and their screenshots older than the configured retention period.';

    public function handle(): int
    {
        $days = (int) config('problem_reports.retention_days');
        if ($days < 1) {
            $this->error('problem_reports.retention_days must be at least 1.');

            return self::FAILURE;
        }

        $deleted = ProblemReport::where('created_at', '<', now()->subDays($days))->delete();

        $this->info("Deleted {$deleted} problem report(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
