<?php

namespace App\Console\Commands;

use App\Achievements\AchievementCatalogue;
use App\Achievements\BackfillService;
use Illuminate\Console\Command;

class BackfillAchievement extends Command
{
    protected $signature = 'achievements:backfill {id : achievement id, e.g. arffornia:goal_getter} {--dry-run : print who would get it}';

    protected $description = 'Grant an achievement to players who already meet it, badges only (spec 024 D8)';

    public function handle(AchievementCatalogue $catalogue, BackfillService $backfill): int
    {
        $doc = $catalogue->document($this->argument('id'));
        if ($doc === null || ($doc->data['status'] ?? null) !== 'published') {
            $this->error('No published achievement with that id.');

            return self::FAILURE;
        }
        if (! BackfillService::supports($doc)) {
            $this->warn("{$doc->id()} is not backfillable: its trigger ({$doc->trigger()}) or conditions are not recorded on the website.");

            return self::SUCCESS;
        }
        if ($this->option('dry-run')) {
            $candidates = $backfill->candidates($doc);
            $players = count(array_unique(array_map(fn ($c) => $c['user']->id, $candidates)));
            $this->info("{$players} players would get " . count($candidates) . ' levels.');

            return self::SUCCESS;
        }
        $result = $backfill->run($doc, 'console');
        $this->info("{$result['players']} players got {$result['levels']} levels.");

        return self::SUCCESS;
    }
}
