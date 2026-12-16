<?php

namespace Tests\Unit\Content;

use App\Content\ContentFacts;
use App\Content\ContentLint;
use App\Content\ContentSet;
use App\Progression\Finding;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContentLintTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../fixtures/content';

    /** @return array<string, mixed> */
    private static function readJson(string $file): array
    {
        return json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    /** The base set with a case's changes: kits replaced by id, quests and cosmetics replaced whole. */
    private function setFor(array $case): ContentSet
    {
        $document = self::readJson(self::FIXTURES.'/base.json');
        $document['kits'] = array_replace($document['kits'], $case['kits'] ?? []);
        foreach ($case['kits_remove'] ?? [] as $id) {
            unset($document['kits'][$id]);
        }
        if (isset($case['quests'])) {
            $document['quests']['quests'] = $case['quests'];
        }
        if (isset($case['cosmetics'])) {
            $document['cosmetics'] = $case['cosmetics'];
        }
        if (isset($case['paths_mods'])) {
            $document['paths']['paths'][0]['mods'] = $case['paths_mods'];
        }

        return ContentSet::fromDocument($document);
    }

    /** @return list<Finding> */
    private function lint(ContentSet $set, ?ContentFacts $facts = null): array
    {
        return (new ContentLint)->lint($set, $facts ?? ContentFacts::load(self::FIXTURES.'/facts'));
    }

    /** @return list<string> */
    private static function codes(array $findings, string $severity): array
    {
        return array_values(array_map(fn (Finding $f) => $f->code, array_filter($findings, fn (Finding $f) => $f->severity === $severity)));
    }

    public static function cases(): array
    {
        $cases = [];
        foreach (glob(self::FIXTURES.'/cases/*.json') as $file) {
            $case = self::readJson($file);
            $cases["{$case['expect']}: {$case['about']}"] = [$case];
        }

        return $cases;
    }

    public function test_the_base_fixture_has_no_errors(): void
    {
        $findings = $this->lint($this->setFor([]));

        $this->assertSame([], self::codes($findings, 'error'));
    }

    #[DataProvider('cases')]
    public function test_each_fixture_fails_on_its_rule(array $case): void
    {
        $findings = $this->lint($this->setFor($case));

        $this->assertContains($case['expect'], self::codes($findings, $case['severity']));
    }

    public function test_a_draft_quest_breaking_a_rule_is_only_a_warning(): void
    {
        $case = self::readJson(self::FIXTURES.'/cases/quest_gated.json');
        $case['quests'][0]['status'] = 'draft';

        $findings = $this->lint($this->setFor($case));

        $this->assertNotContains('quest_gated', self::codes($findings, 'error'));
        $this->assertContains('quest_gated', self::codes($findings, 'warning'));
    }

    public function test_a_stage_condition_as_high_as_the_gate_satisfies_it(): void
    {
        $case = self::readJson(self::FIXTURES.'/cases/quest_gated.json');
        $case['quests'][0]['criteria']['conditions'] = [['type' => 'all', 'conditions' => [['type' => 'stage_at_least', 'n' => 1]]]];

        $findings = $this->lint($this->setFor($case));

        $this->assertSame([], self::codes($findings, 'error'));
    }

    public function test_without_facts_the_item_checks_are_skipped_and_said_so(): void
    {
        $set = $this->setFor(self::readJson(self::FIXTURES.'/cases/item_unknown.json'));

        $findings = $this->lint($set, new ContentFacts);

        $this->assertContains('facts_missing', self::codes($findings, 'warning'));
        $this->assertNotContains('item_unknown', self::codes($findings, 'error'));
    }

    public function test_a_denylist_pattern_that_matches_nothing_is_reported(): void
    {
        $lint = new ContentLint(null, ['entries' => [['pattern' => 'nomod:*', 'reason' => 'test']]]);

        $findings = $lint->lint($this->setFor([]), ContentFacts::load(self::FIXTURES.'/facts'));

        $this->assertContains('denylist_stale', self::codes($findings, 'warning'));
    }

    public function test_the_shipped_paths_kits_and_quests_pass_content_check(): void
    {
        $findings = (new ContentLint)->lint(ContentSet::fromResources(), ContentFacts::load());

        $errors = array_map(fn (Finding $f) => "{$f->code} {$f->subject}: {$f->message}", array_filter($findings, fn (Finding $f) => $f->isError()));
        $this->assertSame([], array_values($errors));
    }
}
