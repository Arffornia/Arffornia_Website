<?php

namespace App\Content;

use App\Progression\Finding;
use Illuminate\Support\Facades\File;

/**
 * A quest never opens before the goal that unlocks its item, in the small pack nor in the full one. When the two packs
 * lock the item behind different goals, the quest names both in `waits_for` and the site adds the one of `site.pack`.
 */
final class PackGoalLint
{
    /**
     * @param  array<string, PackReach>  $packs  value of site.pack => what that pack lets a player hold
     * @param  array<string, array{needs: list<string>}>  $advancementProofs
     */
    public function __construct(private readonly array $packs, private readonly array $advancementProofs) {}

    public static function ofShippedPacks(): self
    {
        $sources = File::json(resource_path('content/world-sources.json'))['items'];

        return new self([
            'demo-launcher' => PackReach::ofDemo(File::json(base_path('tests/fixtures/content/demo-slice.json')), $sources),
            'launcher' => PackReach::ofFullPack(ContentFacts::load()),
        ], File::json(resource_path('content/advancement-proofs.json'))['advancements']);
    }

    /** @return list<Finding> */
    public function lint(ContentSet $set): array
    {
        $findings = [];
        foreach ($set->questList() as $quest) {
            if ($quest['status'] !== 'published') {
                continue;
            }
            foreach ($this->errors($quest) as $message) {
                $findings[] = new Finding('error', 'pack_goal', $quest['key'], $message);
            }
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $quest
     * @return list<string>
     */
    private function errors(array $quest): array
    {
        $waits = $quest['waits_for'] ?? null;
        if ($waits !== null && array_diff_key($this->packs, $waits) + array_diff_key($waits, $this->packs) !== []) {
            return ['waits_for names each pack once: '.implode(', ', array_keys($this->packs))];
        }
        $criteria = $quest['criteria'];
        $needs = $this->advancementProofs[$criteria['advancement'] ?? '']['needs'] ?? array_filter([$criteria['item'] ?? $criteria['block'] ?? null]);
        $gates = array_map(fn (PackReach $pack) => $pack->lastGoals($needs), $this->packs);

        $errors = [];
        foreach ($waits ?? [] as $pack => $goal) {
            if ($goal !== null && $this->packs[$pack]->milestoneStage($goal) === null) {
                $errors[] = "waits_for {$goal}, which is not a goal of the {$pack} pack";
            }
        }
        if (count(array_unique($gates, SORT_REGULAR)) === 1 || ! $this->isInEveryPack($needs)) {
            return $errors;
        }
        $always = array_column(array_filter($criteria['conditions'] ?? [], fn (array $condition) => $condition['type'] === 'team_has'), 'milestone');
        foreach ($gates as $pack => $goals) {
            foreach (array_diff($goals, $always, [$waits[$pack] ?? null]) as $goal) {
                $errors[] = "opens before {$goal}, which unlocks its item in the {$pack} pack: name it in waits_for";
            }
        }

        return $errors;
    }

    /** @param list<string> $items */
    private function isInEveryPack(array $items): bool
    {
        foreach ($this->packs as $pack) {
            if (array_filter($items, fn (string $item) => ! $pack->hasMod($item)) !== []) {
                return false;
            }
        }

        return true;
    }
}
