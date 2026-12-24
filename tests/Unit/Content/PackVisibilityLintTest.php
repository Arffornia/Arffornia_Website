<?php

namespace Tests\Unit\Content;

use App\Content\ContentSet;
use App\Content\PackVisibility;
use App\Content\PackVisibilityLint;
use App\Progression\Finding;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PackVisibilityLintTest extends TestCase
{
    public function test_every_shipped_entry_a_pack_cannot_reach_is_listed_and_nothing_else(): void
    {
        $this->assertSame([], $this->findings());
    }

    /** @return array<string, array{array<string, mixed>, list<string>}> */
    public static function newAchievements(): array
    {
        $smallPack = ['error pack_impossible arffornia:new'];

        return [
            'a stage the small pack does not have' => [['criteria' => ['trigger' => 'stage_opened', 'stage' => 5]], $smallPack],
            'more goals than the small pack has' => [['criteria' => ['trigger' => 'milestone_delivered', 'count' => true], 'target' => 44], $smallPack],
            'a goal of the full pack' => [['criteria' => ['trigger' => 'milestone_delivered', 'milestone' => 'create/display_boards']], [...$smallPack, ...$smallPack]],
            'a multiblock no pack has' => [['criteria' => ['trigger' => 'multiblock_formed', 'multiblock' => 'arffornia:nothing']], [...$smallPack, ...$smallPack]],
            'a machine that has no recipe to run' => [['criteria' => ['trigger' => 'multiblock_formed', 'multiblock' => 'arffornia:spectrometer']], [...$smallPack, ...$smallPack]],
            'a machine of both packs' => [['criteria' => ['trigger' => 'multiblock_formed', 'multiblock' => 'arffornia:smelter']], []],
            'an unproven advancement' => [['criteria' => ['trigger' => 'advancement_earned', 'advancement' => 'minecraft:end/elytra']], [...$smallPack, ...$smallPack]],
            'a mod the small pack lacks, hidden without a line' => [['criteria' => ['trigger' => 'item_crafted', 'item' => 'oritech:motor']], []],
            'every goal but none more' => [['criteria' => ['trigger' => 'milestone_delivered', 'count' => true], 'target' => 43], []],
        ];
    }

    /**
     * @param  array<string, mixed>  $achievement
     * @param  list<string>  $expected
     */
    #[DataProvider('newAchievements')]
    public function test_a_new_achievement_is_refused_in_each_pack_that_makes_it_impossible(array $achievement, array $expected): void
    {
        $new = $achievement + ['id' => 'arffornia:new', 'category' => 'fun', 'source' => 'game', 'tier' => 'bronze'];

        $this->assertSame($expected, $this->findings(achievements: [$new]));
    }

    public function test_only_the_levels_out_of_reach_are_refused(): void
    {
        $levels = [['level' => 1, 'tier' => 'bronze', 'target' => 10], ['level' => 2, 'tier' => 'silver', 'target' => 100]];
        $new = ['id' => 'arffornia:new', 'category' => 'fun', 'source' => 'game', 'criteria' => ['trigger' => 'milestone_delivered', 'count' => true], 'levels' => $levels];

        $this->assertSame(['error pack_impossible arffornia:new#2'], $this->findings(achievements: [$new]));
    }

    public function test_a_cosmetic_nothing_gives_is_refused(): void
    {
        $new = ['key' => 'arffornia:hat/new', 'status' => 'published', 'price' => null];

        $this->assertSame(array_fill(0, 2, 'error pack_impossible arffornia:hat/new'), $this->findings(cosmetics: [$new]));
    }

    public function test_a_quest_of_a_later_stage_is_refused_once_its_line_is_removed(): void
    {
        $packs = $this->packs();
        unset($packs['demo-launcher']['hidden']['quests']['arffornia:workshop/deep_miner']);

        $this->assertSame(['error pack_impossible arffornia:workshop/deep_miner'], $this->findings($packs));
    }

    public function test_a_line_for_something_possible_is_refused(): void
    {
        $packs = $this->packs();
        $packs['demo-launcher']['hidden']['achievements']['arffornia:liftoff'] = 'wrong';
        $packs['demo-launcher']['hidden']['news']['typo'] = 'wrong';

        $this->assertSame(['error pack_visibility arffornia:liftoff', 'error pack_visibility typo'], $this->findings($packs));
    }

    public function test_the_mods_of_the_small_pack_follow_its_facts(): void
    {
        $packs = $this->packs();
        $packs['demo-launcher']['mods'][] = 'oritech';

        $this->assertContains('error pack_visibility demo-launcher', $this->findings($packs));
    }

    /** @return array<string, array<string, mixed>> */
    private function packs(): array
    {
        return PackVisibility::ofShippedPacks()->packs();
    }

    /**
     * @param  array<string, array<string, mixed>>|null  $packs
     * @param  list<array<string, mixed>>  $achievements  added to the shipped ones
     * @param  list<array<string, mixed>>  $cosmetics  added to the shipped ones
     * @return list<string>
     */
    private function findings(?array $packs = null, array $achievements = [], array $cosmetics = []): array
    {
        $findings = PackVisibilityLint::ofShippedPacks(new PackVisibility($packs ?? $this->packs()))->lint(
            ContentSet::fromResources(),
            [...File::json(resource_path('achievements/catalogue.json'))['achievements'], ...$achievements],
            [...File::json(resource_path('cosmetics/catalogue.json'))['cosmetics'], ...$cosmetics],
        );

        return array_map(fn (Finding $finding) => "{$finding->severity} {$finding->code} {$finding->subject}", $findings);
    }
}
