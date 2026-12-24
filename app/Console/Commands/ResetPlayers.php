<?php

namespace App\Console\Commands;

use App\Services\PlayersResetService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ResetPlayers extends Command
{
    protected $signature = 'players:reset {--write : Really reset every player. Without it nothing is written}';

    protected $description = 'Brings every player back to a first join and keeps accounts, ranks, roles and purchases. Shows the counts only, unless --write is given.';

    public function handle(PlayersResetService $players): int
    {
        $write = (bool) $this->option('write');
        $this->line(sprintf('Environment %s, database %s.', app()->environment(), DB::connection()->getDatabaseName()));

        try {
            $kept = $players->kept();
            $changes = $write ? $players->reset() : $players->preview();
        } catch (RuntimeException $e) {
            $this->error('Nothing was written. '.$e->getMessage());

            return self::FAILURE;
        }
        $this->show($write ? 'Erased or set to zero' : 'Would be erased or set to zero', $changes);
        $this->show($write ? 'Kept' : 'Would be kept', $kept);

        if ($write) {
            $this->info('Every player starts at zero.');
        } else {
            $this->warn('Dry run: nothing was written. Take and check a backup, stop the game server, then add --write.');
        }

        return self::SUCCESS;
    }

    /** @param array<string, int> $counts */
    private function show(string $title, array $counts): void
    {
        $this->table([$title, 'Rows'], array_map(null, array_keys($counts), array_values($counts)));
    }
}
