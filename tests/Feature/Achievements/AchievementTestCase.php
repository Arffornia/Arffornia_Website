<?php

namespace Tests\Feature\Achievements;

use App\Achievements\AchievementCatalogue;
use App\Achievements\AchievementDocument;
use App\Models\Achievement;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\ApiTestCase;

abstract class AchievementTestCase extends ApiTestCase
{
    protected const GAME = 'progression_editor';

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('achievements:seed-catalogue');
    }

    protected function doc(string $name): AchievementDocument
    {
        return app(AchievementCatalogue::class)->document('arffornia:'.$name);
    }

    /** A minimal valid document, overridable. */
    protected function document(array $overrides = []): array
    {
        return array_replace_recursive([
            'format' => 'arffornia.achievement/1', 'id' => 'arffornia:test_badge', 'version' => 1, 'category' => 'factory', 'source' => 'game',
            'name' => ['en' => 'Test', 'fr' => 'Test'], 'description' => ['en' => 'Do a thing', 'fr' => 'Fais un truc'],
            'icon' => ['item' => 'minecraft:stone'], 'visibility' => 'visible', 'announce' => 'team',
            'criteria' => ['trigger' => 'multiblock_formed'], 'tier' => 'bronze',
        ], $overrides);
    }

    protected function unlock(User $player, string $name, int $level = 1, array $extra = []): TestResponse
    {
        return $this->asService(self::GAME)->postJson('/api/achievements/unlocks', ['unlocks' => [[
            'player_uuid' => $player->uuid, 'achievement_id' => 'arffornia:'.$name, 'level' => $level, 'occurred_at' => now()->subMinute()->toIso8601String(), ...$extra,
        ]]]);
    }

    protected function publishTest(array $overrides = []): Achievement
    {
        $result = app(AchievementCatalogue::class)->save($this->document($overrides), 'test');

        return app(AchievementCatalogue::class)->publish($result['achievement'], 'test');
    }
}
