<?php

namespace Tests\Unit\Content;

use App\Content\ContentSet;
use Tests\TestCase;

/**
 * The early content of the private demo against its progression (docs `slice-2026-12.json`), which is not the
 * published model `content:check` reads. The fixture comes from scripts/content/demo_slice_facts.py.
 */
class DemoSliceContentTest extends TestCase
{
    /** A new player gets the kits of levels 1 and 2 and the early quests during stage 1. */
    public function test_early_kits_and_quests_ask_for_nothing_beyond_stage_one(): void
    {
        $content = ContentSet::fromResources();
        $late = [];
        foreach ($content->pathsByKey() as $path) {
            foreach (array_filter($path['levels'], fn (array $level) => $level['level'] <= 2) as $level) {
                foreach ($content->kits[$level['kit']]['contents'] as $entry) {
                    $late += $this->beyondStageOne("kit {$level['kit']}", $entry['item']);
                }
            }
        }
        foreach ($content->questList() as $quest) {
            $target = $quest['criteria']['item'] ?? $quest['criteria']['block'] ?? null;
            if ($quest['band'] === 'early' && $quest['status'] !== 'retired' && $target !== null) {
                $late += $this->beyondStageOne("quest {$quest['key']}", $target);
            }
        }

        $this->assertSame([], $late);
    }

    public function test_no_kit_holds_an_item_a_milestone_unlocks(): void
    {
        $locked = $this->slice()['locked'];
        $held = [];
        foreach (ContentSet::fromResources()->kits as $id => $kit) {
            foreach (array_column($kit['contents'], 'item') as $item) {
                if (isset($locked[$item])) {
                    $held[] = "{$id}: {$item}";
                }
            }
        }

        // Known: what replaces the jar in this kit is not decided yet (website#309).
        $this->assertSame(['arcane_4: ars_nouveau:source_jar'], $held);
    }

    /** @return array<string, string> empty when the item is there at stage 1 */
    private function beyondStageOne(string $where, string $item): array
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
        $stage = $stage === 'never' ? 'never' : max((int) $stage, $slice['locked'][$item] ?? 0);

        return $stage === 'never' || $stage > 1 ? ["{$where}: {$item}" => "stage {$stage}"] : [];
    }

    /** @return array{locked: array<string, int>, reach: array<string, list<string>>} */
    private function slice(): array
    {
        return json_decode(file_get_contents(base_path('tests/fixtures/content/demo-slice.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
