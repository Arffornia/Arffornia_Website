<?php

namespace App\Mods;

/**
 * The pack's mod catalogue for /mods and the home page, read from resources/mods.json.
 * That file is a snapshot of Arffornia_Provisioning (config/launcher/modList.json) and the docs mod tags,
 * refreshed by `php artisan mods:refresh`; names, logos and descriptions in it are hand-written.
 */
class ModCatalog
{
    public const PATH = 'mods.json';

    private ?array $data = null;

    public function packCount(): int
    {
        return $this->data()['pack_count'];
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
        ], $this->data()['mods']);
    }

    public function featured(?string $locale = null): array
    {
        $byId = array_column($this->mods($locale), null, 'id');

        return array_values(array_filter(array_map(fn (string $id) => $byId[$id] ?? null, $this->data()['featured'])));
    }

    /** @return array<string, int> mods per tag, in the catalogue's tag order, tags without mods left out */
    public function tagCounts(): array
    {
        $counts = array_fill_keys($this->tags(), 0);
        foreach ($this->data()['mods'] as $mod) {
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
        return $this->data()['others'];
    }

    private function data(): array
    {
        return $this->data ??= json_decode(file_get_contents(resource_path(self::PATH)), true, 512, JSON_THROW_ON_ERROR);
    }
}
