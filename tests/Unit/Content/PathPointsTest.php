<?php

namespace Tests\Unit\Content;

use App\Content\ContentFacts;
use App\Content\ContentSet;
use App\Content\PackReach;
use App\Content\PathPoints;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The points each path can really give (spec 027 pacing), in the pack of the private demo and in the full pack. */
class PathPointsTest extends TestCase
{
    /** Four friends open stage 2 on the third beta evening and stage 3 only at the end of the fifth. */
    private const LAST_STAGE_PLAYED_IN_THE_BETA = 2;

    /** @return array<string, array{string}> */
    public static function paths(): array
    {
        return ['workshop' => ['workshop'], 'arcane' => ['arcane'], 'grower' => ['grower'], 'frontier' => ['frontier']];
    }

    #[DataProvider('paths')]
    public function test_a_path_reaches_level_five_during_the_beta_even_without_one_of_its_quests(string $path): void
    {
        $quests = $this->demo()->quests($path, self::LAST_STAGE_PLAYED_IN_THE_BETA);

        $this->assertGreaterThanOrEqual($this->lastLevel(), $this->demo()->until($path, self::LAST_STAGE_PLAYED_IN_THE_BETA) - max($quests));
    }

    #[DataProvider('paths')]
    public function test_level_five_waits_for_the_second_stage_of_the_demo(string $path): void
    {
        $this->assertLessThan($this->lastLevel(), $this->demo()->until($path, 1));
    }

    #[DataProvider('paths')]
    public function test_a_path_reaches_level_five_in_the_full_pack(string $path): void
    {
        $this->assertGreaterThanOrEqual($this->lastLevel(), $this->full()->until($path, $this->fullPack()->lastStage));
    }

    public function test_every_advancement_a_published_quest_names_has_a_proof_whose_items_exist(): void
    {
        $facts = ContentFacts::load();
        $unproven = [];
        foreach ($this->advancementQuests() as $quest) {
            $proof = $this->proofs()[$quest['criteria']['advancement']] ?? null;
            if ($proof === null || array_filter($proof['needs'], fn (string $item) => ! $facts->hasItem($item)) !== []) {
                $unproven[] = $quest['key'];
            }
        }

        $this->assertSame([], $unproven);
    }

    public function test_no_advancement_quest_opens_before_its_items_are_within_reach(): void
    {
        $early = [];
        foreach ($this->advancementQuests() as $quest) {
            foreach (['demo' => $this->demo(), 'full' => $this->full()] as $pack => $points) {
                $needed = $points->targetStage($quest);
                $waits = array_column($quest['criteria']['conditions'] ?? [], 'n');
                if ($needed !== null && $needed > max([1, ...$waits])) {
                    $early[] = "{$quest['key']}: stage {$needed} in the {$pack} pack";
                }
            }
        }

        $this->assertSame([], $early);
    }

    public function test_a_quest_whose_mod_is_not_in_the_pack_gives_no_points(): void
    {
        $quest = ['criteria' => ['trigger' => 'entity_killed', 'entity' => 'twilightforest:naga']];

        $this->assertNull($this->demo()->firstStage($quest));
        $this->assertSame(1, $this->full()->firstStage($quest));
    }

    public function test_a_quest_that_waits_for_a_stage_the_pack_does_not_have_gives_no_points(): void
    {
        $quest = ['criteria' => ['trigger' => 'machine_output', 'conditions' => [['type' => 'stage_at_least', 'n' => 5]]]];

        $this->assertNull($this->demo()->firstStage($quest));
        $this->assertSame(5, $this->full()->firstStage($quest));
    }

    public function test_a_quest_on_one_stage_or_one_milestone_counts_from_that_stage(): void
    {
        $stage = ['criteria' => ['trigger' => 'stage_opened', 'stage' => 4]];
        $milestone = ['criteria' => ['trigger' => 'milestone_delivered', 'milestone' => 'ars_nouveau/ritual_flight']];

        $this->assertSame(4, $this->demo()->firstStage($stage));
        $this->assertSame(4, $this->demo()->firstStage($milestone));
        $this->assertNull($this->full()->firstStage($milestone));
    }

    /** @return list<array<string, mixed>> */
    private function advancementQuests(): array
    {
        return array_values(array_filter(ContentSet::fromResources()->questList(), fn (array $quest) => $quest['status'] === 'published'
            && $quest['criteria']['trigger'] === 'advancement_earned'));
    }

    private function lastLevel(): int
    {
        return (int) max(config('paths.levels'));
    }

    private function demo(): PathPoints
    {
        $slice = File::json(base_path('tests/fixtures/content/demo-slice.json'));
        $sources = File::json(resource_path('content/world-sources.json'))['items'];

        return new PathPoints(ContentSet::fromResources(), PackReach::ofDemo($slice, $sources), $this->proofs());
    }

    private function full(): PathPoints
    {
        return new PathPoints(ContentSet::fromResources(), $this->fullPack(), $this->proofs());
    }

    private function fullPack(): PackReach
    {
        return PackReach::ofFullPack(ContentFacts::load());
    }

    /** @return array<string, array{needs: list<string>, why: string}> */
    private function proofs(): array
    {
        return File::json(resource_path('content/advancement-proofs.json'))['advancements'];
    }
}
