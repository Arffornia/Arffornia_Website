<?php

namespace App\Console\Commands;

use App\Content\FactsBuilder;
use Illuminate\Console\Command;

class BuildContentFacts extends Command
{
    protected $signature = 'content:facts
        {--dump= : folder written by `/arffornia dump recipes` (items.jsonl, recipes.jsonl, tags.json)}
        {--model= : progression model document: the live GET /api/progression/model, or a generator proposal}
        {--lock= : the modpack lockfile the dump was made from, hashed into meta.json}
        {--out= : output folder, resources/content-facts by default}';

    protected $description = 'Build the content facts content:check and content:draft read (spec 027): pack items and tags, milestone unlocks and deliveries';

    public function handle(FactsBuilder $builder): int
    {
        if (! $this->option('dump') || ! $this->option('model')) {
            $this->error('--dump and --model are required');

            return self::FAILURE;
        }
        $counts = $builder->build($this->option('dump'), $this->option('model'), $this->option('out') ?: resource_path('content-facts'), $this->option('lock') ?: null);
        $this->info("items {$counts['items']}, tags {$counts['tags']}, unlocks {$counts['unlocks']}, deliveries {$counts['deliveries']}");

        return self::SUCCESS;
    }
}
