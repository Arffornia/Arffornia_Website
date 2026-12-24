<?php

namespace App\Paths;

use App\Rewards\RewardCatalog;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Paths, levels and kits from files (spec 027 P8): `resources/paths/paths.json` and `resources/kits/<id>.json`, the
 * kit files in the RewardCatalog format so CI can check them.
 */
class PathCatalogue
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $paths = null;

    /** @var list<string> */
    private array $coreMods = [];

    /** @return array<string, array<string, mixed>> path key => definition */
    public function paths(): array
    {
        if ($this->paths === null) {
            $document = json_decode((string) file_get_contents(resource_path('paths/paths.json')), true, flags: JSON_THROW_ON_ERROR);
            $this->coreMods = $document['core_mods'];
            $this->paths = collect($document['paths'])->keyBy('key')->all();
        }

        return $this->paths;
    }

    /** @return list<string> the mods every pack has, the small one included */
    public function coreMods(): array
    {
        $this->paths();

        return $this->coreMods;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->paths());
    }

    public function has(string $path): bool
    {
        return isset($this->paths()[$path]);
    }

    /** @return array{level: int, name: array{en: string, fr: string}, kit: string, cosmetics: list<string>} */
    public function level(string $path, int $level): array
    {
        foreach ($this->paths()[$path]['levels'] ?? [] as $entry) {
            if ($entry['level'] === $level) {
                return $entry;
            }
        }

        throw new RuntimeException("Unknown level {$level} of path {$path}.");
    }

    public function levelFor(int $xp): int
    {
        $level = 1;
        foreach (config('paths.levels') as $number => $threshold) {
            if ($xp >= $threshold) {
                $level = (int) $number;
            }
        }

        return $level;
    }

    public function maxLevel(): int
    {
        return (int) max(array_keys(config('paths.levels')));
    }

    /**
     * @return array{id: string, label: array{en: string, fr: string}, contents: list<array<string, mixed>>}
     *
     * @throws ValidationException when the kit is not valid reward contents
     */
    public function kit(string $id): array
    {
        if (! preg_match('/^[a-z0-9_]+$/', $id)) {
            throw new RuntimeException("Bad kit id {$id}.");
        }
        $kit = json_decode((string) file_get_contents(resource_path("kits/{$id}.json")), true, flags: JSON_THROW_ON_ERROR);
        $kit['contents'] = RewardCatalog::validate($kit['contents']);

        return $kit;
    }

    /** The reward entries of a level: its kit's items, then its cosmetics. */
    public function levelContents(string $path, int $level): array
    {
        $entry = $this->level($path, $level);
        $cosmetics = array_map(fn (string $key) => ['type' => 'cosmetic', 'key' => $key], $entry['cosmetics']);

        return [...$this->kit($entry['kit'])['contents'], ...$cosmetics];
    }
}
