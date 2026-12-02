<?php

namespace App\Console\Commands;

use App\Models\TutorialEvent;
use Illuminate\Console\Command;

class PruneTutorialEvents extends Command
{
    protected $signature = 'tutorials:prune-events';

    protected $description = 'Deletes tutorial funnel events older than the configured retention period (spec 023 D7).';

    public function handle(): int
    {
        $days = (int) config('tutorial.telemetry_retention_days');
        if ($days < 1) {
            $this->error('tutorial.telemetry_retention_days must be at least 1.');

            return self::FAILURE;
        }

        $deleted = TutorialEvent::where('occurred_at', '<', now()->subDays($days))->delete();

        $this->info("Deleted {$deleted} tutorial event(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
