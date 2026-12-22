<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ListDuplicateUsers extends Command
{
    protected $signature = 'users:list-duplicates';

    protected $description = 'Lists the ids of accounts that share a player UUID. Read-only; prints no name and no UUID.';

    public function handle(): int
    {
        $player = "lower(replace(uuid, '-', ''))";
        $duplicated = DB::table('users')->selectRaw($player)->groupByRaw($player)->havingRaw('count(*) > 1');
        $groups = DB::table('users')->whereIn(DB::raw($player), $duplicated)
            ->orderBy('id')
            ->selectRaw("id, {$player} as player")
            ->get()
            ->groupBy('player');

        if ($groups->isEmpty()) {
            $this->info('No duplicate: every player UUID has one account.');

            return self::SUCCESS;
        }

        $this->table(
            ['Accounts', 'User ids (oldest first)'],
            $groups->map(fn ($accounts) => [$accounts->count(), $accounts->pluck('id')->implode(', ')])->values()->all(),
        );
        $this->error("{$groups->count()} player UUID(s) have more than one account.");

        return self::FAILURE;
    }
}
