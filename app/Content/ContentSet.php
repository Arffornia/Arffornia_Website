<?php

namespace App\Content;

/**
 * The path content `content:check` reads: paths, quests, kits and the cosmetic keys levels may name. Built from the
 * resource files, or from one document (the test fixtures).
 */
final class ContentSet
{
    /**
     * @param  array<string, mixed>  $paths  the paths.json document
     * @param  array<string, mixed>  $quests  the quests.json document
     * @param  array<string, array<string, mixed>>  $kits  kit id (file name) => kit document
     * @param  list<string>  $cosmetics  cosmetic keys of the catalogue
     * @param  array<string, mixed>|null  $contracts  the weekly contracts document, null in fixtures without any
     */
    public function __construct(
        public readonly array $paths,
        public readonly array $quests,
        public readonly array $kits,
        public readonly array $cosmetics,
        public readonly ?array $contracts = null,
    ) {}

    public static function fromResources(): self
    {
        $kits = [];
        foreach (glob(resource_path('kits/*.json')) ?: [] as $file) {
            $kits[basename($file, '.json')] = self::read($file);
        }
        ksort($kits);
        $cosmetics = array_column(self::read(resource_path('cosmetics/catalogue.json'))['cosmetics'], 'key');

        return new self(self::read(resource_path('paths/paths.json')), self::read(resource_path('paths/quests.json')), $kits, $cosmetics,
            self::read(resource_path('contracts/catalogue.json')));
    }

    /** @param array{paths: array<string, mixed>, quests: array<string, mixed>, kits: array<string, array<string, mixed>>, cosmetics?: list<string>, contracts?: array<string, mixed>} $document */
    public static function fromDocument(array $document): self
    {
        return new self($document['paths'], $document['quests'], $document['kits'], $document['cosmetics'] ?? [], $document['contracts'] ?? null);
    }

    /** @return array<string, array<string, mixed>> path key => path */
    public function pathsByKey(): array
    {
        $paths = [];
        foreach ($this->paths['paths'] ?? [] as $path) {
            $paths[$path['key']] = $path;
        }

        return $paths;
    }

    /** @return list<array<string, mixed>> */
    public function questList(): array
    {
        return $this->quests['quests'] ?? [];
    }

    /** Namespaces a path's kits and quests may use (spec 027 P9): its own mods plus the shared ones. */
    public function allowedNamespaces(string $path): array
    {
        return [...($this->pathsByKey()[$path]['mods'] ?? []), ...($this->paths['shared_mods'] ?? [])];
    }

    /** @return array<string, mixed> */
    private static function read(string $file): array
    {
        return json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }
}
