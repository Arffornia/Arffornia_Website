<?php

namespace App\Console\Commands;

use App\Paths\PathCatalogue;
use App\Paths\QuestCatalogue;
use Illuminate\Console\Command;

class SeedPathCatalogue extends Command
{
    protected $signature = 'paths:seed-quests {--path= : quest file, resources/paths/quests.json by default}';

    protected $description = 'Create the path quests of the catalogue file (spec 027) and check every kit; existing quests change only on a higher version';

    public function handle(QuestCatalogue $quests, PathCatalogue $paths): int
    {
        foreach ($paths->keys() as $path) {
            foreach (array_keys(config('paths.levels')) as $level) {
                $paths->levelContents($path, (int) $level);
            }
        }
        $counts = $quests->seed($this->option('path') ?: resource_path('paths/quests.json'));
        $this->info("created {$counts['created']}, updated {$counts['updated']}, unchanged {$counts['unchanged']}; version {$quests->version()}");

        return self::SUCCESS;
    }
}
