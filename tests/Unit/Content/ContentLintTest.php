<?php

namespace Tests\Unit\Content;

use App\Content\ContentFacts;
use App\Content\ContentLint;
use App\Content\ContentSet;
use App\Progression\Finding;
use Illuminate\Support\Facades\File;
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

    /** The base set with a case's changes: kits and quests replaced by id and key, cosmetics replaced whole. */
    private function setFor(array $case): ContentSet
    {
        $document = self::readJson(self::FIXTURES.'/base.json');
        $document['kits'] = array_replace($document['kits'], $case['kits'] ?? []);
        foreach ($case['kits_remove'] ?? [] as $id) {
            unset($document['kits'][$id]);
        }
        if (isset($case['quests'])) {
            $changed = array_column($case['quests'], 'key');
            $kept = array_filter($document['quests']['quests'], fn (array $quest) => ! in_array($quest['key'], $changed, true));
            $document['quests']['quests'] = [...array_values($kept), ...$case['quests']];
        }
        if (isset($case['contracts'])) {
            $document['contracts'] = ['version' => 1, 'contracts' => $case['contracts']];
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

    public function test_a_waived_kit_item_may_come_before_its_stage(): void
    {
        $lint = new ContentLint(null, ['entries' => [], 'kit_waivers' => [['item' => 'create:brass_hand', 'reason' => 'decoration']]]);

        $findings = $lint->lint($this->setFor(self::readJson(self::FIXTURES.'/cases/kit_reach.json')), ContentFacts::load(self::FIXTURES.'/facts'));

        $this->assertNotContains('kit_reach', self::codes($findings, 'error'));
    }

    public function test_facts_built_from_two_different_models_are_refused(): void
    {
        $dir = sys_get_temp_dir().'/content-facts-stale-'.bin2hex(random_bytes(4));
        File::copyDirectory(self::FIXTURES.'/facts', $dir);
        file_put_contents("{$dir}/reach.json", str_replace('fixture-model', 'another-model', (string) file_get_contents("{$dir}/reach.json")));

        $findings = $this->lint($this->setFor([]), ContentFacts::load($dir));

        $this->assertContains('facts_stale', self::codes($findings, 'error'));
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

    public function test_every_shipped_path_opens_with_its_land_and_four_early_quests(): void
    {
        $early = array_filter(ContentSet::fromResources()->questList(), fn (array $quest) => $quest['band'] === 'early' && $quest['status'] === 'published');

        $this->assertSame(['workshop' => 5, 'arcane' => 5, 'grower' => 5, 'frontier' => 5], array_count_values(array_column($early, 'path')));
    }

    public function test_a_crafted_item_proven_by_the_world_sources_is_not_a_drop(): void
    {
        $facts = ContentFacts::load();

        $this->assertSame(0, $facts->reach('occultism:book_of_binding_bound_djinni'));
        $this->assertFalse($facts->drops('occultism:book_of_binding_bound_djinni'));
        $this->assertTrue($facts->drops('occultism:spirit_attuned_gem'));
    }
}
