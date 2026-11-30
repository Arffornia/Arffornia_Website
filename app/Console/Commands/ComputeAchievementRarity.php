<?php

namespace App\Console\Commands;

use App\Achievements\AchievementCatalogue;
use App\Achievements\RarityService;
use Illuminate\Console\Command;

class ComputeAchievementRarity extends Command
{
    protected $signature = 'achievements:nightly';

    protected $description = 'Retire ended seasonal achievements and recompute rarity shares (spec 024)';

    public function handle(AchievementCatalogue $catalogue, RarityService $rarity): int
    {
        $retired = $catalogue->retireExpired();
        $levels = $rarity->compute();
        $this->info("retired {$retired}, rarity of {$levels} levels computed for " . count($rarity->eligibleUsers()) . ' eligible players');

        return self::SUCCESS;
    }
}
