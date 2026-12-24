<?php

namespace App\Console\Commands;

use App\Opening\OpeningCheck;
use App\Opening\OpeningFinding;
use App\Paths\PathProgress;
use Illuminate\Console\Command;

class CheckOpening extends Command
{
    protected $signature = 'opening:check
        {--seed : First load the cosmetics, quests and achievements shipped with the site, and give players the path cosmetics they missed}';

    protected $description = 'Say what this website still needs before players join, and how to fix it. Exit code 1 when something would stop them.';

    public function handle(PathProgress $progress): int
    {
        if ($this->option('seed') && ! $this->seed($progress)) {
            return self::FAILURE;
        }

        // Made after the seeding: some services keep in memory what they read first.
        $findings = $this->laravel->make(OpeningCheck::class)->run();
        foreach ($findings as $finding) {
            $this->report($finding);
        }

        $errors = $this->count($findings, OpeningFinding::ERROR);
        $warnings = $this->count($findings, OpeningFinding::WARNING);
        $this->newLine();
        if ($errors > 0) {
            $this->error("Not ready: {$errors} to fix, {$warnings} to look at.");

            return self::FAILURE;
        }
        $this->info($warnings > 0 ? "Ready. {$warnings} to look at, none stops a player." : 'Ready.');

        return self::SUCCESS;
    }

    /** Only what comes with the site and never overwrites an edit: the same commands can run at any time. */
    private function seed(PathProgress $progress): bool
    {
        foreach (['cosmetics:seed-catalogue', 'paths:seed-quests', 'achievements:seed-catalogue'] as $command) {
            $this->line($command);
            if ($this->call($command) !== self::SUCCESS) {
                return false;
            }
        }
        $this->info("path cosmetics given to players who missed them: {$progress->restoreCosmetics()}");
        $this->newLine();

        return true;
    }

    private function report(OpeningFinding $finding): void
    {
        $line = "{$finding->subject}: {$finding->message}";
        match ($finding->status) {
            OpeningFinding::OK => $this->line("<info>ok     </info> {$line}"),
            OpeningFinding::WARNING => $this->line("<comment>look   </comment> {$line}"),
            default => $this->line("<fg=red>MISSING</> {$line}"),
        };
        if ($finding->fix !== null) {
            $this->line("        Fix: {$finding->fix}");
        }
    }

    /** @param list<OpeningFinding> $findings */
    private function count(array $findings, string $status): int
    {
        return count(array_filter($findings, fn (OpeningFinding $finding) => $finding->status === $status));
    }
}
