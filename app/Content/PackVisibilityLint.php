<?php

namespace App\Content;

use App\Achievements\AchievementDocument;
use App\Contracts\ContractCatalogue;
use App\Progression\Finding;
use App\Wiki\WikiRepository;
use Illuminate\Support\Facades\File;

/**
 * Nothing impossible is shown, in either pack: what a player of the pack can never do or get is listed in
 * `resources/content/pack-visibility.json`, and nothing else is. Contracts and crates cannot be hidden, so they must fit.
 */
final class PackVisibilityLint
{
    private const FILE = 'resources/content/pack-visibility.json';

    /** The Particle Accelerator: its machines only run recipes of this type. */
    private const ACCELERATOR_RECIPE = 'arffornia:accelerator';

    private const NO_ACCELERATOR_RECIPE = 'no recipe runs in the Particle Accelerator';

    private const ACCELERATOR_PAGES = ['multiblocks/particle_injector', 'multiblocks/spectrometer', 'multiblocks/calorimeter', 'multiblocks/quantum_trap', 'multiblocks/void_analyser'];

    /**
     * @param  array<string, PackReach>  $packs  value of site.pack => what that pack lets a player hold
     * @param  array<string, array{needs: list<string>, why: string}>  $advancementProofs
     * @param  list<string>  $multiblocks  formed blocks the mod reports in multiblock_formed
     */
    public function __construct(
        private readonly PackVisibility $visibility,
        private readonly array $packs,
        private readonly array $advancementProofs,
        private readonly array $multiblocks,
    ) {}

    public static function ofShippedPacks(?PackVisibility $visibility = null): self
    {
        return new self(
            $visibility ?? PackVisibility::ofShippedPacks(),
            PackReach::ofShippedPacks(),
            File::json(resource_path('content/advancement-proofs.json'))['advancements'],
            File::json(resource_path('content/trigger-registry.json'))['values']['multiblock'],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $achievements  documents of achievements/catalogue.json
     * @param  list<array<string, mixed>>  $cosmetics  entries of cosmetics/catalogue.json
     * @return list<Finding>
     */
    public function lint(ContentSet $set, array $achievements, array $cosmetics): array
    {
        $documents = $this->visibility->packs();
        $findings = [];
        foreach ($this->packs as $name => $pack) {
            $document = $documents[$name] ?? null;
            if ($document === null) {
                $findings[] = new Finding('error', 'pack_visibility', $name, 'the pack is missing from '.self::FILE);

                continue;
            }
            if ($document['mods'] !== null && array_diff($document['mods'], $pack->mods) + array_diff($pack->mods, $document['mods']) !== []) {
                $findings[] = new Finding('error', 'pack_visibility', $name, 'mods in '.self::FILE.' are not those of the pack: '.implode(', ', $pack->mods));
            }
            $impossible = [
                'quests' => $this->quests($set, $pack, $document['mods']),
                'achievements' => $this->achievements($achievements, $pack, $document['mods']),
                'cosmetics' => $this->cosmetics($set, $cosmetics),
                'wiki' => $this->wikiPages($pack),
            ];
            foreach ($impossible as $kind => $reasons) {
                $marked = $document['hidden'][$kind] ?? [];
                foreach (array_diff_key($reasons, $marked) as $key => $reason) {
                    $findings[] = new Finding('error', 'pack_impossible', $key, "impossible in the {$name} pack, {$reason}: change it, or list it under {$kind} in ".self::FILE);
                }
                foreach (array_keys(array_diff_key($marked, $reasons)) as $key) {
                    $findings[] = new Finding('error', 'pack_visibility', $key, "hidden in the {$name} pack although a player can have it: remove it from {$kind} in ".self::FILE);
                }
            }
            foreach (array_diff(array_keys($document['hidden']['news'] ?? []), array_column(require resource_path('news/showcase.php'), 'slug')) as $slug) {
                $findings[] = new Finding('error', 'pack_visibility', $slug, 'names no post of resources/news/showcase.php');
            }
            array_push($findings, ...$this->contracts($set, $name, $pack), ...$this->crates($name, $pack));
        }

        return $findings;
    }

    /**
     * Published quests the pack never lets a player finish. Those of a mod it does not have need no line.
     *
     * @param  list<string>|null  $mods
     * @return array<string, string> key => why
     */
    private function quests(ContentSet $set, PackReach $pack, ?array $mods): array
    {
        $points = new PathPoints($set, $pack, $this->advancementProofs);
        $impossible = [];
        foreach ($set->questList() as $quest) {
            if ($quest['status'] === 'published' && PackVisibility::usesOnly($quest['criteria'], $mods) && $points->firstStage($quest) === null) {
                $impossible[$quest['key']] = "its target or conditions are out of reach in {$pack->lastStage} stages";
            }
        }

        return $impossible;
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @param  list<string>|null  $mods
     * @return array<string, string> `id`, or `id#level` when a lower level can be reached => why
     */
    private function achievements(array $documents, PackReach $pack, ?array $mods): array
    {
        $impossible = [];
        foreach ($documents as $document) {
            $doc = new AchievementDocument($document);
            if (! PackVisibility::usesOnly($doc->criteria(), $mods)) {
                continue;
            }
            $reasons = [];
            foreach ($doc->levels() as $level) {
                $reasons[$level['level']] = $this->unreachable($doc->criteria(), $level['target'], $pack);
            }
            $reasons = array_filter($reasons);
            if (count($reasons) === count($doc->levels())) {
                $impossible[$doc->id()] = reset($reasons);

                continue;
            }
            foreach ($reasons as $level => $reason) {
                $impossible["{$doc->id()}#{$level}"] = $reason;
            }
        }

        return $impossible;
    }

    /** @param array<string, mixed> $criteria */
    private function unreachable(array $criteria, int $target, PackReach $pack): ?string
    {
        $stage = max([0, $criteria['stage'] ?? 0, $criteria['min_stage'] ?? 0, ...array_column($criteria['conditions'] ?? [], 'n')]);
        if ($stage > $pack->lastStage) {
            return "it asks for stage {$stage} of {$pack->lastStage}";
        }
        if ($criteria['trigger'] === 'milestone_delivered' && ($criteria['count'] ?? false) === true && $target > $pack->goalCount()) {
            return "it asks for {$target} goals of {$pack->goalCount()}";
        }
        $goals = array_filter([$criteria['milestone'] ?? null, ...array_column($criteria['conditions'] ?? [], 'milestone')]);
        foreach ($goals as $goal) {
            if ($pack->milestoneStage($goal) === null) {
                return "{$goal} is not a goal of it";
            }
        }
        $multiblock = $criteria['multiblock'] ?? null;
        if ($multiblock !== null && ! in_array($multiblock, $this->multiblocks, true)) {
            return "{$multiblock} is no multiblock the game reports";
        }
        if ($multiblock !== null && in_array('multiblocks/'.explode(':', $multiblock, 2)[1], self::ACCELERATOR_PAGES, true) && ! $this->hasAcceleratorRecipe()) {
            return self::NO_ACCELERATOR_RECIPE;
        }
        $advancement = $criteria['advancement'] ?? null;
        if ($advancement !== null && ! isset($this->advancementProofs[$advancement])) {
            return "{$advancement} has no entry in resources/content/advancement-proofs.json";
        }
        $items = [...array_filter([$criteria['item'] ?? null, $criteria['trigger'] === 'place_block' ? $criteria['block'] ?? null : null]),
            ...$this->advancementProofs[$advancement]['needs'] ?? []];
        foreach ($items as $item) {
            if ($pack->itemStage($item) === null) {
                return "{$item} is out of reach";
            }
        }

        return null;
    }

    /**
     * Published cosmetics no path level, price or product gives. Supporter ones follow PAYMENTS_ENABLED at run time.
     *
     * @param  list<array<string, mixed>>  $cosmetics
     * @return array<string, string>
     */
    private function cosmetics(ContentSet $set, array $cosmetics): array
    {
        $given = array_merge(...array_column(config('payments.products'), 'cosmetics'));
        foreach ($set->pathsByKey() as $path) {
            array_push($given, ...array_merge(...array_column($path['levels'], 'cosmetics')));
        }
        $orphans = array_filter($cosmetics, fn (array $cosmetic) => $cosmetic['status'] === 'published' && $cosmetic['price'] === null
            && ! in_array($cosmetic['key'], $given, true));

        return array_fill_keys(array_column($orphans, 'key'), 'no path, price or product gives it');
    }

    /** @return array<string, string> page path => why */
    private function wikiPages(PackReach $pack): array
    {
        $impossible = [];
        foreach ((new WikiRepository(config('wiki.path'), []))->pages('en') as $page) {
            if ($page->itemIds !== [] && array_filter($page->itemIds, fn (string $item) => $pack->itemStage($item) !== null) === []) {
                $impossible[$page->path] = 'none of its items is within reach';
            }
        }

        return $this->hasAcceleratorRecipe() ? $impossible : $impossible + array_fill_keys(self::ACCELERATOR_PAGES, self::NO_ACCELERATOR_RECIPE);
    }

    private function hasAcceleratorRecipe(): bool
    {
        $types = array_map(fn (string $file) => File::json($file)['type'], glob(config('wiki.path').'/recipes/*.json') ?: []);

        return in_array(self::ACCELERATOR_RECIPE, $types, true);
    }

    /** @return list<Finding> */
    private function contracts(ContentSet $set, string $name, PackReach $pack): array
    {
        $findings = [];
        foreach ($set->contracts['contracts'] ?? [] as $contract) {
            $stage = ContractCatalogue::stage($contract['criteria']);
            $target = $contract['criteria']['item'] ?? $contract['criteria']['entity'];
            if ($stage > $pack->lastStage || ! $pack->hasMod($target) || isset($contract['criteria']['item']) && ($pack->itemStage($target) ?? PHP_INT_MAX) > $stage) {
                $findings[] = new Finding('error', 'pack_impossible', $contract['key'], "{$target} is out of reach at stage {$stage} in the {$name} pack: a contract must fit every pack");
            }
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function crates(string $name, PackReach $pack): array
    {
        $findings = [];
        foreach (File::json(resource_path('crates/crates.json'))['crates'] as $id => $crate) {
            foreach ($crate['loot'] as $entry) {
                if (! $pack->hasMod($entry['item'])) {
                    $findings[] = new Finding('error', 'pack_impossible', $id, "{$entry['item']} is not in the {$name} pack: a crate must fit every pack");
                }
            }
        }

        return $findings;
    }
}
