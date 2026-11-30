<?php

namespace App\Console\Commands;

use App\Achievements\AchievementCatalogue;
use Illuminate\Console\Command;

class SeedAchievementCatalogue extends Command
{
    protected $signature = 'achievements:seed-catalogue {--path= : catalogue file, resources/achievements/catalogue.json by default}';

    protected $description = 'Create and publish the starting achievements (spec 024); entries already there change only on a higher version';

    public function handle(AchievementCatalogue $catalogue): int
    {
        $counts = $catalogue->seed($this->option('path') ?: resource_path('achievements/catalogue.json'), 'seed');
        $retired = $catalogue->retireExpired();
        $this->info("created {$counts['created']}, updated {$counts['updated']}, unchanged {$counts['unchanged']}, retired {$retired}; catalogue version {$catalogue->version()}");

        return self::SUCCESS;
    }
}
