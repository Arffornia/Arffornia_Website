<?php

namespace App\Mods;

use InvalidArgumentException;

/**
 * The mods of the pack players get (config site.pack) for /mods and the home page, read from resources/mods.json.
 * That file is a snapshot of each Arffornia_Provisioning pack (config/<pack>/modList.json) and the docs mod tags,
 * refreshed by `php artisan mods:refresh`; names, logos and descriptions in it are hand-written.
 */
class ModCatalog
{
    public const PATH = 'mods.json';

    private const FEATURED_COUNT = 6;

    private ?array $data = null;

    public function packCount(): int
    {
        return $this->pack()['count'];
    }

    /** @return list<string> */
    public function tags(): array
    {
        return $this->data()['tags'];
    }

    /** @return list<array{id: string, name: string, tags: list<string>, logo: string, description: string}> */
    public function mods(?string $locale = null): array
    {
        $locale = ($locale ?? app()->getLocale()) === 'fr' ? 'fr' : 'en';

        return array_map(fn (array $mod) => [
            'id' => $mod['id'],
            'name' => $mod['name'],
            'tags' => $mod['tags'],
            'logo' => $mod['logo'],
            'description' => $mod['description'][$locale],
        ], $this->packMods());
    }

    public function featured(?string $locale = null): array
    {
        $byId = array_column($this->mods($locale), null, 'id');

        $featured = array_filter(array_map(fn (string $id) => $byId[$id] ?? null, $this->data()['featured']));

        return array_slice(array_values($featured), 0, self::FEATURED_COUNT);
    }

    /** @return array<string, int> mods per tag, in the catalogue's tag order, tags without mods left out */
    public function tagCounts(): array
    {
        $counts = array_fill_keys($this->tags(), 0);
        foreach ($this->packMods() as $mod) {
            foreach ($mod['tags'] as $tag) {
                $counts[$tag] = ($counts[$tag] ?? 0) + 1;
            }
        }
        arsort($counts);

        return array_filter($counts);
    }

    /** @return list<string> the untagged mods of the pack: libraries, APIs, client helpers */
    public function others(): array
    {
        return $this->pack()['others'];
    }

    /** @return array{count: int, mods: list<string>, others: list<string>} */
    private function pack(): array
    {
        $name = config('site.pack');

        return $this->data()['packs'][$name] ?? throw new InvalidArgumentException("Pack [{$name}] is not in ".self::PATH);
    }

    private function packMods(): array
    {
        $ids = $this->pack()['mods'];

        return array_values(array_filter($this->data()['mods'], fn (array $mod) => in_array($mod['id'], $ids, true)));
    }

    private function data(): array
    {
        return $this->data ??= json_decode(file_get_contents(resource_path(self::PATH)), true, 512, JSON_THROW_ON_ERROR);
    }
}
