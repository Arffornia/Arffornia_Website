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
     * @param  array<string, int|null>  $packReach  item => the first stage a player can hold it at with every mod, null for never; absent means from the start
     * @param  array<string, int|null>  $coreReach  the same with the core mods only
     * @param  list<string>  $coreMods
     * @param  array<string, true>  $drops  items a loot table, a loot modifier or the world gives
     * @param  array<string, true>  $advancements
     * @param  bool  $isComplete  reach.json and world.json are there, and reach.json comes from the same model as progression.json
     */
    public function __construct(
        private readonly array $items = [],
        private readonly array $tags = [],
        public readonly array $milestones = [],
        public readonly array $unlocks = [],
        public readonly array $deliveries = [],
        public readonly array $meta = [],
        private readonly array $packReach = [],
        private readonly array $coreReach = [],
        public readonly array $coreMods = [],
        private readonly array $drops = [],
        private readonly array $advancements = [],
        public readonly int $biomes = 0,
        public readonly bool $isComplete = false,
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
        $isComplete = is_file("{$dir}/reach.json") && is_file("{$dir}/world.json");
        $reach = $isComplete ? self::read("{$dir}/reach.json") : ['pack' => [], 'core' => [], 'core_mods' => [], 'model_sha256' => null];
        $world = $isComplete ? self::read("{$dir}/world.json") : ['drops' => [], 'advancements' => [], 'biomes' => 0];
        $sources = self::read(resource_path('content/world-sources.json'))['items'];
        $stages = array_map(fn (array $source) => $source['stage'], $sources);

        return new self(
            $items['items'],
            array_fill_keys($items['tags'], true),
            $progression['milestones'],
            $progression['unlocks'],
            $progression['deliveries'],
            $meta,
            array_replace(self::stages($reach['pack']), $stages),
            array_replace(self::stages($reach['core']), $stages),
            $reach['core_mods'],
            self::flat($world['drops']) + array_fill_keys(array_keys(array_filter($sources, fn (array $source) => $source['drops'] ?? true)), true),
            self::flat($world['advancements']),
            $world['biomes'],
            $isComplete && $reach['model_sha256'] === ($meta['model']['sha256'] ?? null),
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

    /** The first stage a player can hold the item at, following every recipe; null when nothing makes it. */
    public function reach(string $id): ?int
    {
        return array_key_exists($id, $this->packReach) ? $this->packReach[$id] : 0;
    }

    /** The same with only the core mods installed. */
    public function coreReach(string $id): ?int
    {
        return array_key_exists($id, $this->coreReach) ? $this->coreReach[$id] : 0;
    }

    /** Something drops the item, so a player can pick it up from the ground. */
    public function drops(string $id): bool
    {
        return isset($this->drops[$id]);
    }

    public function hasAdvancement(string $id): bool
    {
        return isset($this->advancements[$id]);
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

    /**
     * @param  array<string, array<string, list<string>>>  $byStage
     * @return array<string, int|null>
     */
    private static function stages(array $byStage): array
    {
        $stages = [];
        foreach ($byStage as $stage => $grouped) {
            $stages += array_fill_keys(array_keys(self::flat($grouped)), $stage === 'never' ? null : (int) $stage);
        }

        return $stages;
    }

    /**
     * @param  array<string, list<string>>  $grouped  namespace => paths
     * @return array<string, true>
     */
    private static function flat(array $grouped): array
    {
        $ids = [];
        foreach ($grouped as $namespace => $paths) {
            foreach ($paths as $path) {
                $ids["{$namespace}:{$path}"] = true;
            }
        }

        return $ids;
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
