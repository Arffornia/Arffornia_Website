<?php

namespace App\Content;

use RuntimeException;

/**
 * Builds the content facts from a recipe dump of the pack (`/arffornia dump recipes`: items.jsonl, recipes.jsonl,
 * tags.json) and a progression model document (the live `GET /api/progression/model` or a generator proposal).
 * Deterministic: the same inputs give the same files, so a refresh shows as a reviewable diff.
 */
final class FactsBuilder
{
    /** @return array{items: int, tags: int, unlocks: int, deliveries: int} */
    public function build(string $dumpDir, string $modelFile, string $outDir, ?string $lockFile = null): array
    {
        foreach (['items.jsonl', 'recipes.jsonl', 'tags.json'] as $file) {
            if (! is_file("{$dumpDir}/{$file}")) {
                throw new RuntimeException("{$dumpDir}/{$file} is missing: point --dump at the folder `/arffornia dump recipes` wrote");
            }
        }
        $model = json_decode((string) file_get_contents($modelFile), true, flags: JSON_THROW_ON_ERROR);
        if (! isset($model['milestones']) || ! is_array($model['milestones'])) {
            throw new RuntimeException("{$modelFile} is not a progression model document (no milestones)");
        }

        $items = $this->items("{$dumpDir}/items.jsonl", "{$dumpDir}/recipes.jsonl");
        $tags = array_keys(json_decode((string) file_get_contents("{$dumpDir}/tags.json"), true, flags: JSON_THROW_ON_ERROR));
        sort($tags);
        $progression = $this->progression($model);

        if (! is_dir($outDir) && ! mkdir($outDir, 0755, true)) {
            throw new RuntimeException("cannot create {$outDir}");
        }
        file_put_contents("{$outDir}/items.json", $this->itemsJson($items, $tags));
        file_put_contents("{$outDir}/progression.json", json_encode($progression, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
        file_put_contents("{$outDir}/meta.json", json_encode([
            'format' => 'arffornia.content-facts/1',
            'dump' => [
                'items_sha256' => hash_file('sha256', "{$dumpDir}/items.jsonl"),
                'recipes_sha256' => hash_file('sha256', "{$dumpDir}/recipes.jsonl"),
                'tags_sha256' => hash_file('sha256', "{$dumpDir}/tags.json"),
            ],
            'model' => [
                'file' => basename($modelFile),
                'sha256' => hash_file('sha256', $modelFile),
                'version' => $model['version'] ?? null,
                'status' => $model['status'] ?? null,
                'source' => $model['source'] ?? null,
            ],
            'modpack_lock_sha256' => $lockFile !== null ? hash_file('sha256', $lockFile) : null,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

        return [
            'items' => array_sum(array_map('count', $items)),
            'tags' => count($tags),
            'unlocks' => count($progression['unlocks']),
            'deliveries' => count($progression['deliveries']),
        ];
    }

    /** @return array<string, array<string, string>> */
    private function items(string $itemsFile, string $recipesFile): array
    {
        $items = [];
        foreach ($this->lines($itemsFile) as $row) {
            [$namespace, $path] = explode(':', $row['id'], 2);
            $items[$namespace][$path] = str_starts_with((string) ($row['name_key'] ?? ''), 'block.') ? 'b' : '';
        }
        foreach ($this->lines($recipesFile) as $row) {
            $result = $row['result']['item'] ?? null;
            if (($row['type'] ?? null) !== 'minecraft:crafting' || ! is_string($result) || ! str_contains($result, ':')
                // Clearing or dyeing an item gives it back: that is not a way to craft a first one.
                || in_array([$result], $row['ingredients'] ?? [], true)) {
                continue;
            }
            [$namespace, $path] = explode(':', $result, 2);
            if (isset($items[$namespace][$path]) && ! str_contains($items[$namespace][$path], 'c')) {
                $items[$namespace][$path] .= 'c';
            }
        }
        ksort($items);
        foreach ($items as &$paths) {
            ksort($paths);
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $model
     * @return array{model: array<string, mixed>, milestones: array<string, int>, unlocks: array<string, mixed>, deliveries: array<string, mixed>}
     */
    private function progression(array $model): array
    {
        $milestones = [];
        $unlocks = [];
        $deliveries = [];
        foreach ($model['milestones'] as $milestone) {
            $key = (string) $milestone['key'];
            $stage = (int) $milestone['stage'];
            $milestones[$key] = $stage;
            foreach ($milestone['unlocks'] ?? [] as $unlock) {
                $this->keepEarliest($unlocks, (string) $unlock['item'], ['stage' => $stage, 'milestone' => $key]);
            }
            foreach ($milestone['validation']['items'] ?? [] as $delivery) {
                $this->keepEarliest($deliveries, (string) $delivery['item'], ['stage' => $stage, 'milestone' => $key, 'count' => (int) ($delivery['count'] ?? 1)]);
            }
        }
        ksort($milestones);
        ksort($unlocks);
        ksort($deliveries);

        return [
            'model' => ['version' => $model['version'] ?? null, 'status' => $model['status'] ?? null],
            'milestones' => $milestones,
            'unlocks' => $unlocks,
            'deliveries' => $deliveries,
        ];
    }

    /** Earliest stage wins; on a tie the smaller milestone key, so the output does not depend on file order. */
    private function keepEarliest(array &$map, string $item, array $entry): void
    {
        $current = $map[$item] ?? null;
        if ($current === null || [$entry['stage'], $entry['milestone']] < [$current['stage'], $current['milestone']]) {
            $map[$item] = $entry;
        }
    }

    /** @return \Generator<int, array<string, mixed>> */
    private function lines(string $file): \Generator
    {
        $handle = fopen($file, 'r');
        if ($handle === false) {
            throw new RuntimeException("cannot read {$file}");
        }
        try {
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if ($line !== '') {
                    yield json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * One namespace per line: the file stays small and a refresh diffs by mod.
     *
     * @param  array<string, array<string, string>>  $items
     * @param  list<string>  $tags
     */
    private function itemsJson(array $items, array $tags): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
        $lines = [];
        foreach ($items as $namespace => $paths) {
            $lines[] = '    '.json_encode((string) $namespace, $flags).': '.json_encode((object) $paths, $flags);
        }

        return "{\n  \"format\": \"arffornia.content-items/1\",\n  \"items\": {\n".implode(",\n", $lines)."\n  },\n  \"tags\": ".json_encode($tags, $flags)."\n}\n";
    }
}
