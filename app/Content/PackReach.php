<?php

namespace App\Content;

use Closure;
use Illuminate\Support\Facades\File;

/** What one pack lets a player hold, and from which stage of its progression. */
final class PackReach
{
    /**
     * @param  list<string>  $mods  namespaces of the pack's items
     * @param  array<string, int>  $milestones  milestone key => stage
     * @param  Closure(string): ?int  $stageOf  the first stage a player holds an item at, null for never
     * @param  array<string, array{stage: int, milestone: string}>  $locked  item => the milestone that unlocks it
     */
    private function __construct(
        public readonly array $mods,
        private readonly array $milestones,
        public readonly int $lastStage,
        private readonly Closure $stageOf,
        private readonly array $locked,
    ) {}

    /** @return array<string, self> value of site.pack => what that pack lets a player hold */
    public static function ofShippedPacks(): array
    {
        $sources = File::json(resource_path('content/world-sources.json'))['items'];

        return [
            'demo-launcher' => self::ofDemo(File::json(base_path('tests/fixtures/content/demo-slice.json')), $sources),
            'launcher' => self::ofFullPack(ContentFacts::load()),
        ];
    }

    public static function ofFullPack(ContentFacts $facts): self
    {
        $mods = array_values(array_unique(array_map(fn (string $id) => explode(':', $id, 2)[0], $facts->ids())));

        return new self($mods, $facts->milestones, max($facts->milestones), function (string $item) use ($facts): ?int {
            $reach = $facts->hasItem($item) ? $facts->reach($item) : null;

            return $reach === null ? null : max($reach, $facts->unlocks[$item]['stage'] ?? 0);
        }, $facts->unlocks);
    }

    /**
     * The private demo, from `tests/fixtures/content/demo-slice.json` (scripts/content/demo_slice_facts.py).
     *
     * @param  array{mods: list<string>, locked: array<string, array{stage: int, milestone: string}>, reach: array<string, list<string>>}  $slice
     * @param  array<string, array{stage: int}>  $worldSources  the items of resources/content/world-sources.json
     */
    public static function ofDemo(array $slice, array $worldSources): self
    {
        $milestones = array_column($slice['locked'], 'stage', 'milestone');
        $first = [];
        foreach ($slice['reach'] as $stage => $items) {
            $first += array_fill_keys($items, $stage === 'never' ? null : (int) $stage);
        }
        $first = array_replace($first, array_map(fn (array $source) => $source['stage'], $worldSources));

        return new self($slice['mods'], $milestones, max($milestones), function (string $item) use ($first, $slice): ?int {
            $reach = array_key_exists($item, $first) ? $first[$item] : 0;

            return $reach === null ? null : max($reach, $slice['locked'][$item]['stage'] ?? 0);
        }, $slice['locked']);
    }

    public function hasMod(string $id): bool
    {
        return in_array(explode(':', $id, 2)[0], $this->mods, true);
    }

    public function itemStage(string $item): ?int
    {
        return $this->hasMod($item) ? ($this->stageOf)($item) : null;
    }

    /**
     * The milestones a player finishes last to hold all these items: those of the latest stage that locks one.
     *
     * @param  list<string>  $items
     * @return list<string>
     */
    public function lastGoals(array $items): array
    {
        $gates = array_values(array_intersect_key($this->locked, array_flip($items)));
        $last = $gates === [] ? 0 : max(array_column($gates, 'stage'));

        return array_values(array_unique(array_column(array_filter($gates, fn (array $gate) => $gate['stage'] === $last), 'milestone')));
    }

    public function goalCount(): int
    {
        return count($this->milestones);
    }

    public function milestoneStage(string $milestone): ?int
    {
        return $this->milestones[$milestone] ?? null;
    }
}
