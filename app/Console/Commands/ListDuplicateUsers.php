<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ListDuplicateUsers extends Command
{
    protected $signature = 'users:list-duplicates';

    protected $description = 'Lists the ids of accounts that share a player UUID or store it in another format. Read-only; prints no name and no UUID.';

    private const PLAYER = "lower(replace(uuid, '-', ''))";

    public function handle(): int
    {
        $duplicated = DB::table('users')->selectRaw(self::PLAYER)->groupByRaw(self::PLAYER)->havingRaw('count(*) > 1');
        $groups = DB::table('users')->whereIn(DB::raw(self::PLAYER), $duplicated)
            ->orderBy('id')
            ->selectRaw('id, '.self::PLAYER.' as player')
            ->get()
            ->groupBy('player');
        // Login looks for 32 lowercase hex digits, so it would not find these accounts and would create new ones.
        $misspelled = DB::table('users')
            ->whereRaw('length('.self::PLAYER.') = 32 and uuid <> '.self::PLAYER)
            ->orderBy('id')
            ->pluck('id');

        if ($groups->isEmpty() && $misspelled->isEmpty()) {
            $this->info('No duplicate: every player UUID has one account.');

            return self::SUCCESS;
        }

        if ($groups->isNotEmpty()) {
            $this->table(
                ['Accounts', 'User ids (oldest first)'],
                $groups->map(fn ($accounts) => [$accounts->count(), $accounts->pluck('id')->implode(', ')])->values()->all(),
            );
            $this->error("{$groups->count()} player UUID(s) have more than one account.");
        }
        if ($misspelled->isNotEmpty()) {
            $this->error("{$misspelled->count()} account(s) store their UUID with dashes or capitals, user ids: {$misspelled->implode(', ')}.");
        }

        return self::FAILURE;
    }
}
