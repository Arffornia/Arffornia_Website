<?php

namespace App\Console\Commands;

use App\Content\ContentFacts;
use App\Content\ContentSet;
use App\Content\QuestDrafter;
use Illuminate\Console\Command;

class DraftPathContent extends Command
{
    protected $signature = 'content:draft
        {path : path key from paths.json}
        {--per-band= : drafts per band, config paths.drafts.per_band by default}
        {--out= : output file, resources/paths/drafts/<path>.json by default}';

    protected $description = 'Propose draft quests and kit items for a path from the content facts (spec 027); never edits the catalogue';

    public function handle(): int
    {
        $set = ContentSet::fromResources();
        $path = (string) $this->argument('path');
        if (! isset($set->pathsByKey()[$path])) {
            $this->error("unknown path {$path}");

            return self::FAILURE;
        }
        $facts = ContentFacts::load();
        if ($facts->isEmpty()) {
            $this->error('no content facts: run php artisan content:facts first');

            return self::FAILURE;
        }

        $names = fn (string $locale) => json_decode((string) file_get_contents(resource_path("item-names/{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);
        $perBand = $this->option('per-band') !== null ? (int) $this->option('per-band') : null;
        $drafts = (new QuestDrafter($names('en'), $names('fr')))->draft($path, $set, $facts, $perBand);

        $out = $this->option('out') ?: resource_path("paths/drafts/{$path}.json");
        if (! is_dir(dirname($out))) {
            mkdir(dirname($out), 0755, true);
        }
        file_put_contents($out, json_encode($drafts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");

        $report = $drafts['report'];
        $this->info(count($drafts['quests']).' draft quests, '.count($drafts['kit_candidates'])." kit candidates -> {$out}");
        $this->table(['', 'early', 'mid', 'late'], [
            ['published XP', ...array_values(array_slice($report['published_xp'], 0, 3))],
            ['draft XP', ...array_values($report['draft_xp'])],
        ]);
        $this->line("published XP with the tour: {$report['published_xp']['total_with_tour']} (level 5 needs ".max($report['levels']).')');
        $this->table(['mod', 'published', 'drafts'], array_map(fn ($mod, $row) => [$mod, $row['published'], $row['drafts']], array_keys($report['quests_per_mod']), $report['quests_per_mod']));

        return self::SUCCESS;
    }
}
