<?php

namespace App\Console\Commands;

use App\Content\ContentFacts;
use App\Content\ContentLint;
use App\Content\ContentSet;
use App\Content\PackGoalLint;
use App\Content\PackVisibilityLint;
use App\Progression\Finding;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CheckContent extends Command
{
    protected $signature = 'content:check {--json : print the findings as JSON}';

    protected $description = 'Check paths, kits and quests (spec 027 check-content), and that nothing impossible in a pack is shown: schemas, quest grammar, pack items, gates, denylist, pacing';

    public function handle(): int
    {
        $set = ContentSet::fromResources();
        $findings = [...(new ContentLint)->lint($set, ContentFacts::load()), ...PackGoalLint::ofShippedPacks()->lint($set),
            ...PackVisibilityLint::ofShippedPacks()->lint($set, File::json(resource_path('achievements/catalogue.json'))['achievements'],
                File::json(resource_path('cosmetics/catalogue.json'))['cosmetics'])];
        $errors = count(array_filter($findings, fn (Finding $f) => $f->isError()));

        if ($this->option('json')) {
            $this->line(json_encode($findings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            foreach ($findings as $finding) {
                $line = "{$finding->severity} {$finding->code} {$finding->subject}: {$finding->message}";
                $finding->isError() ? $this->error($line) : $this->warn($line);
            }
            $this->info($errors.' errors, '.(count($findings) - $errors).' warnings');
        }

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
