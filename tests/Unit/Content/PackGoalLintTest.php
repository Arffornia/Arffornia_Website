<?php

namespace Tests\Unit\Content;

use App\Content\ContentSet;
use App\Content\PackGoalLint;
use App\Progression\Finding;
use Tests\TestCase;

class PackGoalLintTest extends TestCase
{
    private const DEMO = 'create/deployer';

    private const FULL = 'create/display_board';

    public function test_no_shipped_quest_opens_before_the_goal_of_either_pack(): void
    {
        $this->assertSame([], $this->messages(ContentSet::fromResources()));
    }

    public function test_a_quest_that_names_no_goal_is_refused_once_per_pack(): void
    {
        $this->assertCount(2, $this->messages($this->quest(null)));
    }

    public function test_a_quest_that_waits_for_the_goal_of_each_pack_is_accepted(): void
    {
        $this->assertSame([], $this->messages($this->quest(['demo-launcher' => self::DEMO, 'launcher' => self::FULL])));
    }

    public function test_a_pack_left_out_is_refused(): void
    {
        $this->assertSame(['waits_for names each pack once: demo-launcher, launcher'], $this->messages($this->quest(['launcher' => self::FULL])));
    }

    public function test_a_goal_the_pack_does_not_have_is_refused(): void
    {
        $messages = $this->messages($this->quest(['demo-launcher' => 'create/renamed', 'launcher' => self::FULL]));

        $this->assertContains('waits_for create/renamed, which is not a goal of the demo-launcher pack', $messages);
    }

    /** @return list<string> */
    private function messages(ContentSet $set): array
    {
        return array_map(fn (Finding $finding) => $finding->message, PackGoalLint::ofShippedPacks()->lint($set));
    }

    /** @param array<string, string>|null $waitsFor */
    private function quest(?array $waitsFor): ContentSet
    {
        $quest = ['key' => 'arffornia:workshop/test', 'status' => 'published', 'criteria' => ['trigger' => 'place_block', 'block' => 'create:mechanical_crafter']];

        return ContentSet::fromDocument(['paths' => [], 'kits' => [], 'quests' => ['quests' => [$quest + ($waitsFor === null ? [] : ['waits_for' => $waitsFor])]]]);
    }
}
