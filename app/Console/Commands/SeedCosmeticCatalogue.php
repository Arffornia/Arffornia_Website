<?php

namespace App\Console\Commands;

use App\Cosmetics\CosmeticCatalogue;
use Illuminate\Console\Command;

class SeedCosmeticCatalogue extends Command
{
    protected $signature = 'cosmetics:seed-catalogue {--path= : catalogue file, resources/cosmetics/catalogue.json by default}';

    protected $description = 'Create the cosmetics of the catalogue file (spec 027); existing ones change only on a higher asset_version';

    public function handle(CosmeticCatalogue $catalogue): int
    {
        $counts = $catalogue->seed($this->option('path') ?: resource_path('cosmetics/catalogue.json'));
        $this->info("created {$counts['created']}, updated {$counts['updated']}, unchanged {$counts['unchanged']}");

        return self::SUCCESS;
    }
}
