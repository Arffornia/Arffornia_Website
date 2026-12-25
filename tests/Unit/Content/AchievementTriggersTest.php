<?php

namespace Tests\Unit\Content;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** An achievement that asks an event for a field it does not carry is hidden by the game: nobody can ever get it. */
class AchievementTriggersTest extends TestCase
{
    public function test_every_achievement_asks_its_trigger_for_a_field_the_game_sends(): void
    {
        $registry = File::json(resource_path('content/trigger-registry.json'));
        $unknown = [];
        foreach (File::json(resource_path('achievements/catalogue.json'))['achievements'] as $achievement) {
            $criteria = $achievement['criteria'] ?? [];
            $trigger = $registry['triggers'][$criteria['trigger'] ?? ''] ?? null;
            if ($trigger === null || $achievement['source'] !== 'game') {
                continue;
            }
            foreach (array_diff(array_keys($criteria), $registry['reserved']) as $argument) {
                if (! isset($trigger['fields'][preg_replace('/^min_/', '', $argument)])) {
                    $unknown[] = "{$achievement['id']}: {$argument}";
                }
            }
        }

        $this->assertSame([], $unknown);
    }
}
