<?php

namespace App\Console\Commands;

use App\Accounts\PlayerAccounts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DeleteAccount extends Command
{
    protected $signature = 'account:delete
        {player : Minecraft name or UUID}
        {--dry-run : Show what would go, without writing anything}';

    protected $description = 'Deletes a player and their personal data. Their team keeps its progression, real-money payments stay without a name.';

    public function handle(PlayerAccounts $accounts): int
    {
        try {
            $user = $accounts->find((string) $this->argument('player'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf('Environment %s, database %s.', app()->environment(), DB::connection()->getDatabaseName()));
        $this->line("Player {$user->name}, UUID {$user->uuid}, account {$user->id}.");
        $plan = $accounts->preview($user);
        $this->counts('Deleted, with the account and its own progression', $plan['deleted']);
        $this->counts('Kept without the player\'s name', $plan['anonymised']);
        foreach ($plan['teams'] as $team) {
            $this->line("Team {$team}.");
        }

        if ($this->option('dry-run')) {
            $this->warn('Dry run: nothing was written.');

            return self::SUCCESS;
        }
        if (! $this->confirm("Delete {$user->name} for good?")) {
            $this->warn('Nothing was written.');

            return self::FAILURE;
        }

        $accounts->delete($user);
        $this->info('The account is deleted. Backups keep it until they expire, and joining the server again creates a new one.');
        $this->line('Left to do by hand:');
        foreach ($plan['by_hand'] as $task) {
            $this->line("- {$task}");
        }

        return self::SUCCESS;
    }

    /** @param array<string, int> $counts */
    private function counts(string $title, array $counts): void
    {
        $this->table([$title, 'Rows'], array_map(null, array_keys($counts), array_values($counts)));
    }
}
