<?php

namespace Tests\Unit\Content;

use App\Content\ContentFacts;
use App\Content\ContentLint;
use App\Content\ContentSet;
use App\Content\QuestDrafter;
use App\Progression\Finding;
use Tests\TestCase;

class QuestDrafterTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../fixtures/content';

    private function set(): ContentSet
    {
        return ContentSet::fromDocument(json_decode((string) file_get_contents(self::FIXTURES.'/base.json'), true, flags: JSON_THROW_ON_ERROR));
    }

    private function draft(): array
    {
        return (new QuestDrafter(['create:shaft' => 'Shaft'], ['create:shaft' => 'Rotor']))->draft('workshop', $this->set(), ContentFacts::load(self::FIXTURES.'/facts'));
    }

    private function quest(array $drafts, string $item): array
    {
        foreach ($drafts['quests'] as $quest) {
            if (($quest['criteria']['block'] ?? $quest['criteria']['item'] ?? null) === $item) {
                return $quest;
            }
        }
        $this->fail("no draft for {$item}");
    }

    public function test_a_gated_keystone_gets_the_team_has_of_its_milestone(): void
    {
        $quest = $this->quest($this->draft(), 'create:mechanical_crafter');

        $this->assertSame([['type' => 'team_has', 'milestone' => 'create/crafters']], $quest['criteria']['conditions']);
    }

    public function test_an_ungated_delivery_asks_for_a_round_count_with_a_counter(): void
    {
        $quest = $this->quest($this->draft(), 'create:shaft');

        $this->assertSame(['trigger' => 'item_crafted', 'item' => 'create:shaft', 'count' => true, 'target' => 16, 'name' => 'Make 16: Shaft'], [
            ...$quest['criteria'], 'target' => $quest['target'], 'name' => $quest['name']['en'],
        ]);
    }

    public function test_an_item_an_existing_quest_already_targets_is_not_drafted_again(): void
    {
        $targets = array_map(fn ($q) => $q['criteria']['block'] ?? $q['criteria']['item'], $this->draft()['quests']);

        $this->assertNotContains('create:water_wheel', $targets);
    }

    public function test_every_draft_is_a_draft_and_would_pass_content_check_once_published(): void
    {
        $drafts = $this->draft();
        $this->assertSame(['draft'], array_values(array_unique(array_column($drafts['quests'], 'status'))));
        $document = json_decode((string) file_get_contents(self::FIXTURES.'/base.json'), true, flags: JSON_THROW_ON_ERROR);
        $document['quests']['quests'] = [...$document['quests']['quests'], ...array_map(fn ($q) => ['status' => 'published'] + $q, $drafts['quests'])];

        $findings = (new ContentLint)->lint(ContentSet::fromDocument($document), ContentFacts::load(self::FIXTURES.'/facts'));

        $this->assertSame([], array_values(array_filter($findings, fn (Finding $f) => $f->isError())));
    }

    public function test_kit_candidates_are_ungated_convenience_items_not_already_in_a_kit(): void
    {
        $items = array_column($this->draft()['kit_candidates'], 'item');

        $this->assertEqualsCanonicalizing(['create:goggles', 'create:fluid_pipe'], $items);
    }
}
