<?php

namespace Tests\Unit\Content;

use App\Content\ContentSet;
use App\Content\PackReach;
use App\Contracts\ContractCatalogue;
use Tests\TestCase;

/**
 * The content of the private demo against its pack and its progression (docs `slice-2026-12.json`), which is not the
 * published model `content:check` reads. The fixture comes from scripts/content/demo_slice_facts.py.
 */
class DemoSliceContentTest extends TestCase
{
    /** Not a path kit: the owner decides what the paid pack holds, and payments are off in the demo. */
    private const MISSING_FROM_THE_PAID_PACK = [
        'supporter: statues:player_statue',
        'supporter: handcrafted:fancy_painting',
    ];

    public function test_every_kit_holds_only_items_of_the_demo_pack(): void
    {
        $mods = $this->slice()['mods'];
        $missing = $this->kitEntries(fn (array $entry) => ! in_array(explode(':', $entry['item'])[0], $mods, true));

        $this->assertSame(self::MISSING_FROM_THE_PAID_PACK, $missing);
    }

    public function test_no_kit_holds_an_item_a_milestone_unlocks(): void
    {
        $locked = $this->slice()['locked'];

        $this->assertSame([], $this->kitEntries(fn (array $entry) => isset($locked[$entry['item']])));
    }

    public function test_no_kit_holds_an_item_a_player_cannot_make_during_stage_one(): void
    {
        $mods = $this->slice()['mods'];

        $this->assertSame([], $this->kitEntries(fn (array $entry) => in_array(explode(':', $entry['item'])[0], $mods, true)
            && $this->isBeyondStageOne($entry['item'])));
    }

    public function test_no_kit_does_a_real_share_of_a_delivery(): void
    {
        $delivered = $this->slice()['delivered'];
        $share = (float) config('paths.kit_delivery_share');

        $this->assertSame([], $this->kitEntries(fn (array $entry) => isset($delivered[$entry['item']])
            && $entry['count'] > $delivered[$entry['item']] * $share));
    }

    public function test_early_quests_ask_for_nothing_beyond_stage_one(): void
    {
        $late = [];
        foreach ($this->livingQuests() as $key => $quest) {
            $target = $this->target($quest);
            if ($quest['band'] === 'early' && $target !== null && $this->isBeyondStageOne($target)) {
                $late[] = "{$key}: {$target}";
            }
        }

        $this->assertSame([], $late);
    }

    public function test_no_quest_opens_before_the_milestone_that_unlocks_its_target(): void
    {
        $locked = $this->slice()['locked'];
        $early = [];
        foreach ($this->livingQuests() as $key => $quest) {
            $gate = $locked[$this->target($quest) ?? ''] ?? null;
            if ($gate === null) {
                continue;
            }
            $waits = array_filter($quest['criteria']['conditions'] ?? [], fn (array $condition) => match ($condition['type']) {
                'team_has' => ($condition['milestone'] ?? null) === $gate['milestone'],
                'stage_at_least' => $condition['n'] >= $gate['stage'],
                default => false,
            });
            if ($waits === []) {
                $early[] = "{$key} opens before {$gate['milestone']}";
            }
        }

        $this->assertSame([], $early);
    }

    public function test_every_contract_can_be_done_in_the_demo_from_its_own_stage(): void
    {
        $slice = $this->slice();
        $sources = json_decode(file_get_contents(resource_path('content/world-sources.json')), true)['items'];
        $demo = PackReach::ofDemo($slice, $sources);
        $late = [];
        foreach (ContentSet::fromResources()->contracts['contracts'] as $contract) {
            $item = $contract['criteria']['item'] ?? null;
            $stage = ContractCatalogue::stage($contract['criteria']);
            if ($item !== null && ($demo->itemStage($item) ?? PHP_INT_MAX) > $stage) {
                $late[] = "{$contract['key']}: {$item}";
            }
            if (isset($slice['locked'][$contract['decor']]) || isset($slice['delivered'][$contract['decor']])) {
                $late[] = "{$contract['key']} gives {$contract['decor']}";
            }
        }

        $this->assertSame([], $late);
    }

    /**
     * @param  callable(array<string, mixed>): bool  $matches
     * @return list<string> the matching item entries of every kit, as `kit: item`
     */
    private function kitEntries(callable $matches): array
    {
        $found = [];
        foreach (ContentSet::fromResources()->kits as $id => $kit) {
            foreach ($kit['contents'] as $entry) {
                if ($entry['type'] === 'item' && $matches($entry)) {
                    $found[] = "{$id}: {$entry['item']}";
                }
            }
        }

        return $found;
    }

    /** @return array<string, array<string, mixed>> */
    private function livingQuests(): array
    {
        $quests = array_filter(ContentSet::fromResources()->questList(), fn (array $quest) => $quest['status'] !== 'retired');

        return array_column($quests, null, 'key');
    }

    /** @param array<string, mixed> $quest */
    private function target(array $quest): ?string
    {
        return $quest['criteria']['item'] ?? $quest['criteria']['block'] ?? null;
    }

    private function isBeyondStageOne(string $item): bool
    {
        $sources = json_decode(file_get_contents(resource_path('content/world-sources.json')), true)['items'];
        $slice = $this->slice();
        $reach = 0;
        foreach ($slice['reach'] as $stage => $items) {
            if (in_array($item, $items, true)) {
                $reach = $stage;
            }
        }
        $stage = $sources[$item]['stage'] ?? $reach;

        return $stage === 'never' || max((int) $stage, $slice['locked'][$item]['stage'] ?? 0) > 1;
    }

    /**
     * @return array{mods: list<string>, locked: array<string, array{stage: int, milestone: string}>,
     *     delivered: array<string, int>, reach: array<string, list<string>>}
     */
    private function slice(): array
    {
        return json_decode(file_get_contents(base_path('tests/fixtures/content/demo-slice.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
