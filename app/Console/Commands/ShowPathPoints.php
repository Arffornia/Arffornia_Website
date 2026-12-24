<?php

namespace App\Console\Commands;

use App\Content\ContentFacts;
use App\Content\ContentSet;
use App\Content\PackReach;
use App\Content\PathPoints;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ShowPathPoints extends Command
{
    protected $signature = 'content:points {--demo=tests/fixtures/content/demo-slice.json : the facts of the demo pack}';

    protected $description = 'The path points the quests can really give, stage by stage, in the demo pack and in the full pack (spec 027)';

    public function handle(): int
    {
        $sources = File::json(resource_path('content/world-sources.json'))['items'];
        $packs = [
            'demo pack' => PackReach::ofDemo(File::json(base_path($this->option('demo'))), $sources),
            'full pack' => PackReach::ofFullPack(ContentFacts::load()),
        ];
        $proofs = File::json(resource_path('content/advancement-proofs.json'))['advancements'];
        $set = ContentSet::fromResources();
        foreach ($packs as $name => $pack) {
            $points = new PathPoints($set, $pack, $proofs);
            $stages = range(1, $pack->lastStage);
            $rows = [];
            foreach (array_keys($set->pathsByKey()) as $path) {
                $rows[] = [$path, ...array_map(fn (int $stage) => $points->until($path, $stage), $stages)];
            }
            $this->info("{$name}: points with the tour once each stage is open, level 5 at ".max(config('paths.levels')));
            $this->table(['path', ...array_map(fn (int $stage) => "stage {$stage}", $stages)], $rows);
        }

        return self::SUCCESS;
    }
}
