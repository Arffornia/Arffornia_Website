<?php

namespace Tests\Unit\Content;

use App\Content\ContentFacts;
use App\Content\FactsBuilder;
use Tests\TestCase;

class FactsBuilderTest extends TestCase
{
    private const DUMP = __DIR__.'/../../fixtures/content/dump';

    private function build(): ContentFacts
    {
        $out = sys_get_temp_dir().'/content-facts-'.bin2hex(random_bytes(4));
        (new FactsBuilder)->build(self::DUMP, self::DUMP.'/model.json', $out);

        return ContentFacts::load($out);
    }

    public function test_items_carry_whether_they_are_blocks_and_made_at_a_crafting_table(): void
    {
        $facts = $this->build();

        $this->assertTrue($facts->isBlock('create:water_wheel'));
        $this->assertTrue($facts->isCraftedAtTable('create:wrench'));
        $this->assertFalse($facts->isCraftedAtTable('minecraft:diamond'));
        $this->assertTrue($facts->hasTag('#c:ingots/iron'));
    }

    public function test_an_item_is_gated_by_the_earliest_milestone_whatever_the_file_order(): void
    {
        $facts = $this->build();

        $this->assertSame(['stage' => 1, 'milestone' => 'create/water_power'], $facts->unlocks['create:water_wheel']);
        $this->assertSame(['stage' => 1, 'milestone' => 'create/water_power', 'count' => 4], $facts->deliveries['minecraft:diamond']);
    }

    public function test_the_same_inputs_give_the_same_files(): void
    {
        $first = sys_get_temp_dir().'/content-facts-a-'.bin2hex(random_bytes(4));
        $second = sys_get_temp_dir().'/content-facts-b-'.bin2hex(random_bytes(4));

        (new FactsBuilder)->build(self::DUMP, self::DUMP.'/model.json', $first);
        (new FactsBuilder)->build(self::DUMP, self::DUMP.'/model.json', $second);

        foreach (['items.json', 'progression.json', 'meta.json'] as $file) {
            $this->assertFileEquals("{$first}/{$file}", "{$second}/{$file}");
        }
    }
}
