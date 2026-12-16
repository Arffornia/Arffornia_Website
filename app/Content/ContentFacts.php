<?php

namespace App\Content;

/**
 * What the pack and the progression model say about items, committed under `resources/content-facts` by
 * `content:facts` so CI never needs a game server. Empty when the folder has no facts yet.
 */
final class ContentFacts
{
    /**
     * @param  array<string, array<string, string>>  $items  namespace => path => flags (b: a block, c: a crafting-table recipe makes it)
     * @param  array<string, true>  $tags
     * @param  array<string, int>  $milestones  milestone key => stage
     * @param  array<string, array{stage: int, milestone: string}>  $unlocks  item => the earliest milestone that unlocks it
     * @param  array<string, array{stage: int, milestone: string, count: int}>  $deliveries  item => the earliest milestone that asks for it
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        private readonly array $items = [],
        private readonly array $tags = [],
        public readonly array $milestones = [],
        public readonly array $unlocks = [],
        public readonly array $deliveries = [],
        public readonly array $meta = [],
    ) {}

    public static function load(?string $dir = null): self
    {
        $dir ??= resource_path('content-facts');
        if (! is_file("{$dir}/items.json") || ! is_file("{$dir}/progression.json")) {
            return new self;
        }
        $items = self::read("{$dir}/items.json");
        $progression = self::read("{$dir}/progression.json");
        $meta = is_file("{$dir}/meta.json") ? self::read("{$dir}/meta.json") : [];

        return new self(
            $items['items'],
            array_fill_keys($items['tags'], true),
            $progression['milestones'],
            $progression['unlocks'],
            $progression['deliveries'],
            $meta,
        );
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function hasItem(string $id): bool
    {
        [$namespace, $path] = self::split($id);

        return isset($this->items[$namespace][$path]);
    }

    public function isBlock(string $id): bool
    {
        [$namespace, $path] = self::split($id);

        return str_contains($this->items[$namespace][$path] ?? '', 'b');
    }

    public function isCraftedAtTable(string $id): bool
    {
        [$namespace, $path] = self::split($id);

        return str_contains($this->items[$namespace][$path] ?? '', 'c');
    }

    public function hasTag(string $tag): bool
    {
        return isset($this->tags[ltrim($tag, '#')]);
    }

    /** @return list<string> every id, sorted */
    public function ids(): array
    {
        $ids = [];
        foreach ($this->items as $namespace => $paths) {
            foreach (array_keys($paths) as $path) {
                $ids[] = "{$namespace}:{$path}";
            }
        }
        sort($ids);

        return $ids;
    }

    /** @return list<string> */
    public function idsOf(string $namespace): array
    {
        return array_map(fn ($path) => "{$namespace}:{$path}", array_keys($this->items[$namespace] ?? []));
    }

    /** @return array{0: string, 1: string} */
    private static function split(string $id): array
    {
        $parts = explode(':', $id, 2);

        return count($parts) === 2 ? $parts : ['minecraft', $id];
    }

    /** @return array<string, mixed> */
    private static function read(string $file): array
    {
        return json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }
}
