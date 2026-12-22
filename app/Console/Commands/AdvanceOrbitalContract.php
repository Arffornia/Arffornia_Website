<?php

namespace App\Console\Commands;

use App\Contracts\ContractEngine;
use Illuminate\Console\Command;

class AdvanceOrbitalContract extends Command
{
    protected $signature = 'contracts:advance';

    protected $description = 'Applies the orbital contract lifts, openings and payouts that are due (spec 033). Safe to run at any time.';

    public function handle(ContractEngine $engine): int
    {
        if (! config('contracts.enabled')) {
            $this->info('The orbital contract is off.');

            return self::SUCCESS;
        }

        $engine->advance();
        $this->info("Paid {$engine->payOutstanding()} player(s).");

        return self::SUCCESS;
    }
}
