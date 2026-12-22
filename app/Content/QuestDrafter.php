<?php

namespace App\Content;

/**
 * Proposes draft quests and kit items for one path from the content facts, so people only rename and pick (spec 027
 * quests at scale). Deterministic, and correct by construction: a gated target carries the `team_has` of the milestone
 * that unlocks it, every id comes from the pack, every draft is `status: draft`. It never edits the catalogue.
 *
 * Templates:
 * - unlock: the keystone a milestone of the path's mods unlocks (the item named like the milestone, else its first
 *   block): place it, or craft it at a table (gated: mid or late band);
 * - delivery: an ungated item a milestone asks for, made at a crafting table: make the delivered count (early or mid).
 * Items only a machine makes are left out: no trigger sees them leave a machine yet. Drafts alternate between the
 * path's mods so one big mod does not fill a band.
 */
final class QuestDrafter
{
    /**
     * @param  array<string, string>  $namesEn  item id => English display name
     * @param  array<string, string>  $namesFr  item id => French display name
     */
    public function __construct(private readonly array $namesEn = [], private readonly array $namesFr = []) {}

    /** @return array{format: string, path: string, facts: array<string, mixed>, quests: list<array<string, mixed>>, kit_candidates: list<array<string, mixed>>, report: array<string, mixed>} */
    public function draft(string $path, ContentSet $set, ContentFacts $facts, ?int $perBand = null): array
    {
        $perBand ??= (int) config('paths.drafts.per_band');
        $mods = $set->pathsByKey()[$path]['mods'] ?? [];
        $taken = $this->takenTargets($set);
        $keys = array_column($set->questList(), 'key');

        $candidates = [];
        foreach ($this->keystones($facts, $mods) as $milestone => $item) {
            if (! isset($taken[$item])) {
                $gate = $facts->unlocks[$item];
                $band = $gate['stage'] >= (int) config('paths.drafts.late_from_stage') ? 'late' : 'mid';
                $candidates[] = $this->unlockQuest($path, $item, $gate, $band, $facts);
            }
        }
        foreach ($facts->deliveries as $item => $delivery) {
            if (in_array(self::namespace($item), $mods, true) && ! isset($taken[$item]) && ! isset($facts->unlocks[$item]) && $facts->isCraftedAtTable($item)) {
                $reach = $facts->reach($item);
                if ($reach === null) {
                    continue;
                }
                $isFirstEvening = $delivery['stage'] <= 1 && $facts->coreReach($item) === 0 && in_array(self::namespace($item), $facts->coreMods, true);
                $candidates[] = $this->deliveryQuest($path, $item, $delivery, $isFirstEvening ? 'early' : 'mid', $reach);
            }
        }

        $quests = [];
        $perBandCount = [];
        foreach ($this->alternateMods($candidates, $mods) as $quest) {
            $band = $quest['band'];
            if (in_array($quest['key'], $keys, true) || ($perBandCount[$band] ?? 0) >= $perBand) {
                continue;
            }
            $perBandCount[$band] = ($perBandCount[$band] ?? 0) + 1;
            unset($quest['_stage']);
            $quests[] = $quest;
        }
        usort($quests, fn ($a, $b) => [array_search($a['band'], ['early', 'mid', 'late'], true), $a['key']] <=> [array_search($b['band'], ['early', 'mid', 'late'], true), $b['key']]);

        return [
            'format' => 'arffornia.path-drafts/1',
            'path' => $path,
            'facts' => $facts->meta['model'] ?? [],
            'quests' => $quests,
            'kit_candidates' => $this->kitCandidates($path, $set, $facts, $mods),
            'report' => $this->report($path, $set, $quests, $mods),
        ];
    }

    /**
     * One observable item per milestone of the path's mods: the one named like the milestone, else its first block,
     * else its first item crafted at a table.
     *
     * @param  list<string>  $mods
     * @return array<string, string> milestone => item
     */
    private function keystones(ContentFacts $facts, array $mods): array
    {
        $byMilestone = [];
        foreach ($facts->unlocks as $item => $gate) {
            if (in_array(self::namespace($item), $mods, true) && ($facts->isBlock($item) || $facts->isCraftedAtTable($item))) {
                $byMilestone[$gate['milestone']][] = (string) $item;
            }
        }
        ksort($byMilestone);
        $keystones = [];
        foreach ($byMilestone as $milestone => $items) {
            sort($items);
            $named = array_values(array_filter($items, fn ($item) => explode(':', $item, 2)[1] === basename($milestone)));
            $blocks = array_values(array_filter($items, fn ($item) => $facts->isBlock($item)));
            $keystones[$milestone] = $named[0] ?? $blocks[0] ?? $items[0];
        }

        return $keystones;
    }

    /**
     * Candidates by stage, then taking one from each mod in turn.
     *
     * @param  list<array<string, mixed>>  $candidates
     * @param  list<string>  $mods
     * @return list<array<string, mixed>>
     */
    private function alternateMods(array $candidates, array $mods): array
    {
        usort($candidates, fn ($a, $b) => [$a['_stage'], $a['key']] <=> [$b['_stage'], $b['key']]);
        $queues = [];
        foreach ($candidates as $candidate) {
            $queues[self::namespace($this->targetOf($candidate))][] = $candidate;
        }
        $ordered = [];
        while ($queues !== []) {
            foreach ($mods as $mod) {
                if (isset($queues[$mod])) {
                    $ordered[] = array_shift($queues[$mod]);
                    if ($queues[$mod] === []) {
                        unset($queues[$mod]);
                    }
                }
            }
        }

        return $ordered;
    }

    private function targetOf(array $quest): string
    {
        return (string) ($quest['criteria']['block'] ?? $quest['criteria']['item']);
    }

    private function unlockQuest(string $path, string $item, array $gate, string $band, ContentFacts $facts): array
    {
        $place = $facts->isBlock($item);

        return $this->quest($path, $item, $band, $gate['stage'], [
            'trigger' => $place ? 'place_block' : 'item_crafted',
            $place ? 'block' : 'item' => $item,
            'conditions' => [['type' => 'team_has', 'milestone' => $gate['milestone']]],
        ], 1, $place ? ['Place: %s', 'Poser : %s'] : ['Craft: %s', 'Fabriquer : %s']);
    }

    private function deliveryQuest(string $path, string $item, array $delivery, string $band, int $reach): array
    {
        $target = 1;
        while ($target * 2 <= min($delivery['count'], (int) config('paths.drafts.max_target'))) {
            $target *= 2;
        }
        $criteria = ['trigger' => 'item_crafted', 'item' => $item];
        if ($target > 1) {
            $criteria['count'] = true;
        }
        if ($reach > 0) {
            $criteria['conditions'] = [['type' => 'stage_at_least', 'n' => $reach]];
        }

        $names = $target > 1 ? ["Make {$target}: %s", "Produire {$target} : %s"] : ['Craft: %s', 'Fabriquer : %s'];

        return $this->quest($path, $item, $band, $delivery['stage'], $criteria, $target, $names);
    }

    /** @param array{0: string, 1: string} $names English and French name patterns */
    private function quest(string $path, string $item, string $band, int $stage, array $criteria, int $target, array $names): array
    {
        $slug = substr(preg_replace('/[^a-z0-9_]+/', '_', str_replace(':', '_', $item)), 0, 100);
        $name = [
            'en' => mb_substr(str_replace('%s', $this->name($this->namesEn, $item), $names[0]), 0, 80),
            'fr' => mb_substr(str_replace('%s', $this->name($this->namesFr, $item, $this->name($this->namesEn, $item)), $names[1]), 0, 80),
        ];

        return [
            'key' => "arffornia:{$path}/{$slug}",
            'path' => $path,
            'band' => $band,
            'name' => $name,
            // A person writes the real sentence when they pick the draft.
            'description' => $name,
            'xp' => (int) config("paths.drafts.xp.{$band}"),
            'arffs' => (int) config("paths.drafts.arffs.{$band}"),
            'criteria' => $criteria,
            'target' => $target,
            'version' => 1,
            'status' => 'draft',
            '_stage' => $stage,
        ];
    }

    /** Lang files hold some names that are format strings (`%s%sChest`); those fall back. */
    private function name(array $names, string $item, ?string $fallback = null): string
    {
        $name = $names[$item] ?? null;

        return is_string($name) && $name !== '' && ! str_contains($name, '%') ? $name : ($fallback ?? $item);
    }

    /**
     * Convenience items of the path's mods for its kits: ungated, not denylisted, not already in one of its kits.
     *
     * @param  list<string>  $mods
     * @return list<array{type: string, item: string, count: int}>
     */
    private function kitCandidates(string $path, ContentSet $set, ContentFacts $facts, array $mods): array
    {
        $inKits = [];
        foreach ($set->pathsByKey()[$path]['levels'] ?? [] as $level) {
            foreach ($set->kits[$level['kit']]['contents'] ?? [] as $entry) {
                $inKits[$entry['item'] ?? ''] = true;
            }
        }
        $keywords = config('paths.drafts.kit_keywords');
        $excluded = config('paths.drafts.kit_exclude');
        $denylist = new ContentLint;
        $queues = [];
        foreach ($mods as $mod) {
            foreach ($facts->idsOf($mod) as $item) {
                $words = explode('_', explode(':', $item, 2)[1]);
                if (isset($inKits[$item]) || isset($facts->unlocks[$item]) || $denylist->isDenied($item) || ! $facts->isCraftedAtTable($item)
                    || array_intersect($words, $excluded) !== [] || array_intersect($words, $keywords) === []) {
                    continue;
                }
                $queues[$mod][] = ['type' => 'item', 'item' => $item, 'count' => 1];
            }
        }
        $picked = [];
        $size = (int) config('paths.drafts.kit_size') * 2;
        while ($queues !== [] && count($picked) < $size) {
            foreach (array_keys($queues) as $mod) {
                $picked[] = array_shift($queues[$mod]);
                if ($queues[$mod] === []) {
                    unset($queues[$mod]);
                }
            }
        }

        return array_slice($picked, 0, $size);
    }

    /**
     * Published and drafted XP per band, against the level thresholds, and how many quests each mod of the path has.
     *
     * @param  list<array<string, mixed>>  $drafts
     * @param  list<string>  $mods
     * @return array<string, mixed>
     */
    private function report(string $path, ContentSet $set, array $drafts, array $mods): array
    {
        $published = array_values(array_filter($set->questList(), fn ($q) => $q['path'] === $path && $q['status'] === 'published'));
        $xp = fn (array $quests) => array_reduce($quests, fn ($sum, $q) => $sum + $q['xp'], 0);
        $byBand = fn (array $quests) => array_map(fn ($band) => $xp(array_filter($quests, fn ($q) => $q['band'] === $band)), ['early' => 'early', 'mid' => 'mid', 'late' => 'late']);
        $perMod = [];
        foreach ($mods as $mod) {
            $perMod[$mod] = [
                'published' => count(array_filter($published, fn ($q) => $this->targetNamespace($q) === $mod)),
                'drafts' => count(array_filter($drafts, fn ($q) => $this->targetNamespace($q) === $mod)),
            ];
        }
        $tutorial = (int) config('paths.tutorial_xp');

        return [
            'published_xp' => $byBand($published) + ['total_with_tour' => $xp($published) + $tutorial],
            'draft_xp' => $byBand($drafts),
            'levels' => config('paths.levels'),
            'quests_per_mod' => $perMod,
        ];
    }

    private function targetNamespace(array $quest): ?string
    {
        foreach (['item', 'block', 'multiblock'] as $field) {
            if (is_string($quest['criteria'][$field] ?? null)) {
                return self::namespace($quest['criteria'][$field]);
            }
        }

        return null;
    }

    /** @return array<string, true> items an existing quest already targets */
    private function takenTargets(ContentSet $set): array
    {
        $taken = [];
        foreach ($set->questList() as $quest) {
            foreach (['item', 'block', 'multiblock'] as $field) {
                if (is_string($quest['criteria'][$field] ?? null)) {
                    $taken[$quest['criteria'][$field]] = true;
                }
            }
        }

        return $taken;
    }

    private static function namespace(string $id): string
    {
        return explode(':', $id, 2)[0];
    }
}
