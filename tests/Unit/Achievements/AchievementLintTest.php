<?php

namespace Tests\Unit\Achievements;

use App\Achievements\AchievementDocument;
use App\Achievements\AchievementLint;
use App\Achievements\RarityService;
use App\Progression\Finding;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AchievementLintTest extends TestCase
{
    private function base(array $overrides = []): array
    {
        return array_replace_recursive([
            'format' => 'arffornia.achievement/1', 'id' => 'arffornia:t', 'version' => 1, 'category' => 'factory', 'source' => 'game',
            'name' => ['en' => 'Test', 'fr' => 'Test'], 'description' => ['en' => 'Do it', 'fr' => 'Fais-le'], 'icon' => ['item' => 'minecraft:stone'],
            'visibility' => 'visible', 'announce' => 'team', 'criteria' => ['trigger' => 'multiblock_formed'], 'tier' => 'bronze',
        ], $overrides);
    }

    /** @return list<string> */
    private function codes(array $document, array $others = []): array
    {
        return array_map(fn (Finding $f) => $f->code, (new AchievementLint)->lint($document, $others));
    }

    public static function cases(): array
    {
        return [
            'unknown trigger' => [['criteria' => ['trigger' => 'dance']], 'unknown_trigger'],
            'web trigger on a game entry' => [['criteria' => ['trigger' => 'vote_cast']], 'trigger_side'],
            'name over budget' => [['name' => ['fr' => str_repeat('a', 33)]], 'text_budget'],
            'hidden without hint' => [['visibility' => 'hidden'], 'hint_missing'],
            'reward on fun' => [['category' => 'fun', 'rewards' => [['type' => 'key', 'crate' => 'arffornia:vote', 'count' => 1]]], 'reward_on_fun'],
            'item reward' => [['rewards' => [['type' => 'item', 'item' => 'minecraft:diamond', 'count' => 1]]], 'reward_type'],
            'server line on bronze' => [['announce' => 'server'], 'announce_server'],
            'loopable counter' => [['criteria' => ['trigger' => 'place_block', 'count' => true]], 'loopable_counter'],
            'counter of pickups' => [['criteria' => ['trigger' => 'item_obtained', 'item' => 'minecraft:diamond', 'count' => true], 'target' => 8], 'pickup_counter'],
            'counter of picked up amounts' => [['criteria' => ['trigger' => 'item_obtained', 'item' => 'minecraft:diamond', 'count' => 'amount'], 'target' => 8], 'pickup_counter'],
            'a multiblock named by what the game never reports' => [['criteria' => ['multiblock' => 'arffornia:particle_accelerator']], 'unknown_multiblock'],
            'a multiblock named by its controller' => [['criteria' => ['multiblock' => 'arffornia:smelter_controller']], 'unknown_multiblock'],
            'unknown condition' => [['criteria' => ['conditions' => [['type' => 'moon_phase']]]], 'unknown_condition'],
            'missing french' => [['name' => ['fr' => null]], 'schema'],
            'key on a seasonal event' => [['category' => 'event', 'available' => ['from' => '2026-12-20T18:00:00+01:00', 'until' => '2027-01-04T23:59:59+01:00'], 'rewards' => [['type' => 'key', 'crate' => 'arffornia:vote', 'count' => 1]]], 'event_key'],
        ];
    }

    #[DataProvider('cases')]
    public function test_the_lint_flags(array $overrides, string $code): void
    {
        $document = $this->base($overrides);
        if (($overrides['name']['fr'] ?? 'x') === null) {
            unset($document['name']['fr']);
        }

        $this->assertContains($code, $this->codes($document));
    }

    public function test_a_multiblock_the_game_reports_is_allowed(): void
    {
        $this->assertSame([], $this->codes($this->base(['criteria' => ['multiblock' => 'arffornia:smelter']])));
    }

    public function test_a_clean_document_has_no_finding(): void
    {
        $this->assertSame([], $this->codes($this->base()));
    }

    public function test_a_higher_level_that_counts_pickups_is_refused(): void
    {
        $document = $this->base(['criteria' => ['trigger' => 'item_obtained', 'item' => 'minecraft:diamond', 'count' => true]]);
        unset($document['tier']);
        $document['levels'] = [['level' => 1, 'tier' => 'bronze', 'target' => 1], ['level' => 2, 'tier' => 'silver', 'target' => 5]];

        $this->assertContains('pickup_counter', $this->codes($document));
    }

    public function test_picking_up_one_item_is_allowed(): void
    {
        $this->assertSame([], $this->codes($this->base(['criteria' => ['trigger' => 'item_obtained', 'item' => 'minecraft:diamond']])));
    }

    public function test_an_event_without_a_window_may_still_carry_a_key(): void
    {
        $document = $this->base(['category' => 'event', 'source' => 'admin', 'criteria' => ['trigger' => 'event_result'], 'tier' => 'diamond', 'rewards' => [['type' => 'key', 'crate' => 'arffornia:legendary', 'count' => 1]]]);

        $this->assertNotContains('event_key', $this->codes($document));
    }

    public function test_more_than_one_hidden_in_five_is_refused(): void
    {
        $others = [new AchievementDocument($this->base(['id' => 'arffornia:a'])), new AchievementDocument($this->base(['id' => 'arffornia:b', 'visibility' => 'secret']))];

        $this->assertContains('hidden_share', $this->codes($this->base(['visibility' => 'secret']), $others));
    }

    public function test_the_key_budget_counts_every_level_of_the_catalogue(): void
    {
        config(['achievements.key_budget' => 2]);
        $keys = fn (int $n) => [['type' => 'key', 'crate' => 'arffornia:vote', 'count' => $n]];

        $this->assertContains('key_budget', $this->codes($this->base(['rewards' => $keys(2)]), [new AchievementDocument($this->base(['id' => 'arffornia:o', 'rewards' => $keys(1)]))]));
    }

    public function test_the_bronze_level_of_a_counter_carries_no_reward(): void
    {
        $document = $this->base(['criteria' => ['trigger' => 'machine_output', 'count' => true]]);
        unset($document['tier']);
        $document['levels'] = [['level' => 1, 'tier' => 'bronze', 'target' => 10, 'rewards' => [['type' => 'key', 'crate' => 'arffornia:vote', 'count' => 1]]], ['level' => 2, 'tier' => 'silver', 'target' => 50]];

        $this->assertContains('reward_on_bronze_counter', $this->codes($document));
    }

    public function test_rarity_bands(): void
    {
        $this->assertSame(['common', 'uncommon', 'rare', 'epic', 'legendary'], array_map([RarityService::class, 'band'], [0.5, 0.2, 0.05, 0.01, 0.009]));
    }
}
