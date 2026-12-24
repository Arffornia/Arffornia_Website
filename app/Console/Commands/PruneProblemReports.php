<?php

namespace App\Console\Commands;

use App\Models\ProblemReport;
use App\Models\User;
use Illuminate\Console\Command;

class PruneProblemReports extends Command
{
    protected $signature = 'problem-reports:prune';

    protected $description = 'Deletes in-game problem reports and their screenshots older than the configured retention period, and links the others to accounts made since.';

    public function handle(): int
    {
        $days = (int) config('problem_reports.retention_days');
        if ($days < 1) {
            $this->error('problem_reports.retention_days must be at least 1.');

            return self::FAILURE;
        }

        $deleted = ProblemReport::where('created_at', '<', now()->subDays($days))->delete();

        // Someone can report before their website account exists: linked here, so deleting the account deletes the report.
        ProblemReport::whereNull('user_id')
            ->whereIn('player_uuid', User::select('uuid'))
            ->update(['user_id' => User::select('id')->whereColumn('users.uuid', 'problem_reports.player_uuid')->limit(1)]);

        $this->info("Deleted {$deleted} problem report(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
