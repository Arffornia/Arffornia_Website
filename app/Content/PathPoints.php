<?php

namespace App\Content;

/**
 * The path points the published quests can really give in one pack, stage by stage. A quest counts from the stage its
 * conditions open it and its target is within reach; one the pack cannot finish never counts.
 */
final class PathPoints
{
    /** @param array<string, array{needs: list<string>, why: string}> $advancementProofs */
    public function __construct(
        private readonly ContentSet $set,
        private readonly PackReach $pack,
        private readonly array $advancementProofs,
    ) {}

    /** The points of a path once the given stage is open, the end of the tour included. */
    public function until(string $path, int $stage): int
    {
        return (int) config('paths.tutorial_xp') + array_sum($this->quests($path, $stage));
    }

    /** @return array<string, int> quest key => points, for the quests a player can finish at the given stage */
    public function quests(string $path, int $stage): array
    {
        $points = [];
        foreach ($this->set->questList() as $quest) {
            $first = $quest['path'] === $path && $quest['status'] === 'published' ? $this->firstStage($quest) : null;
            if ($first !== null && $first <= $stage) {
                $points[$quest['key']] = $quest['xp'];
            }
        }

        return $points;
    }

    /**
     * The first stage a player can finish the quest at; null when the pack never allows it.
     *
     * @param  array<string, mixed>  $quest
     */
    public function firstStage(array $quest): ?int
    {
        $stages = [$this->conditionStage($quest), $this->targetStage($quest)];
        if (in_array(null, $stages, true) || max($stages) > $this->pack->lastStage) {
            return null;
        }

        return max([1, ...$stages]);
    }

    /**
     * The first stage the pack allows what the quest asks for, whatever its conditions say.
     *
     * @param  array<string, mixed>  $quest
     */
    public function targetStage(array $quest): ?int
    {
        $criteria = $quest['criteria'];

        return match ($criteria['trigger']) {
            'item_crafted', 'item_obtained' => $this->pack->itemStage($criteria['item']),
            'place_block' => $this->pack->itemStage($criteria['block']),
            'interact_block' => $this->pack->hasMod($criteria['block']) ? 1 : null,
            'entity_killed' => $this->pack->hasMod($criteria['entity']) ? 1 : null,
            'advancement_earned' => $this->advancementStage($criteria['advancement']),
            'biomes_explored', 'machine_output' => 1,
            // FTB Chunks is in both packs.
            'claim_entered' => 1,
            'milestone_delivered' => isset($criteria['milestone']) ? $this->pack->milestoneStage($criteria['milestone']) : 1,
            // Stage 1 is open from the start: the first one a team opens is stage 2.
            'stage_opened' => $criteria['stage'] ?? 2,
            default => null,
        };
    }

    private function advancementStage(string $advancement): ?int
    {
        $proof = $this->advancementProofs[$advancement] ?? null;
        if ($proof === null || ! $this->pack->hasMod($advancement)) {
            return null;
        }
        $stages = array_map($this->pack->itemStage(...), $proof['needs']);

        return in_array(null, $stages, true) ? null : max([1, ...$stages]);
    }

    /** @param array<string, mixed> $quest */
    private function conditionStage(array $quest): ?int
    {
        $stage = 1;
        foreach ($quest['criteria']['conditions'] ?? [] as $condition) {
            $opens = match ($condition['type']) {
                'stage_at_least' => $condition['n'],
                'team_has' => $this->pack->milestoneStage($condition['milestone'] ?? ''),
                default => null,
            };
            if ($opens === null) {
                return null;
            }
            $stage = max($stage, $opens);
        }

        return $stage;
    }
}
