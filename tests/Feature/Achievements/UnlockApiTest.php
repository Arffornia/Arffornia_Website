<?php

namespace Tests\Feature\Achievements;

use App\Models\PendingReward;
use App\Models\Team;
use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Support\Facades\DB;

class UnlockApiTest extends AchievementTestCase
{
    public function test_the_same_unlock_twice_records_one_row(): void
    {
        $player = $this->player();

        $this->unlock($player, 'some_assembly')->assertOk()->assertJsonPath('results.0.status', 'recorded');
        $second = $this->unlock($player, 'some_assembly');

        $second->assertJsonPath('results.0.status', 'duplicate');
        $this->assertSame(1, UserAchievement::where('user_id', $player->id)->count());
    }

    public function test_a_game_unlock_for_a_web_achievement_is_refused(): void
    {
        $response = $this->unlock($this->player(), 'civic_duty');

        $response->assertJsonPath('results.0.status', 'refused')->assertJsonPath('results.0.reason', 'wrong_source');
    }

    public function test_a_level_needs_the_level_before_it(): void
    {
        $response = $this->unlock($this->player(), 'goal_getter', 2);

        $response->assertJsonPath('results.0.reason', 'level_order');
    }

    public function test_levels_sent_together_record_in_order(): void
    {
        $player = $this->player();
        $at = now()->subMinute()->toIso8601String();

        $response = $this->asService(self::GAME)->postJson('/api/achievements/unlocks', ['unlocks' => [
            ['player_uuid' => $player->uuid, 'achievement_id' => 'arffornia:goal_getter', 'level' => 2, 'occurred_at' => $at],
            ['player_uuid' => $player->uuid, 'achievement_id' => 'arffornia:goal_getter', 'level' => 1, 'occurred_at' => $at],
        ]]);

        $response->assertJsonPath('results.*.status', ['recorded', 'recorded']);
    }

    public function test_an_event_time_outside_the_window_is_refused_and_inside_with_grace_is_kept(): void
    {
        $this->publishTest(['id' => 'arffornia:season_test', 'category' => 'event', 'criteria' => ['trigger' => 'item_obtained'],
            'available' => ['from' => now()->subDays(3)->toIso8601String(), 'until' => now()->subHours(2)->toIso8601String()]]);
        $player = $this->player();
        $send = fn (string $at) => $this->asService(self::GAME)->postJson('/api/achievements/unlocks', ['unlocks' => [
            ['player_uuid' => $player->uuid, 'achievement_id' => 'arffornia:season_test', 'level' => 1, 'occurred_at' => $at]]]);

        $send(now()->subHour()->toIso8601String())->assertJsonPath('results.0.reason', 'outside_window');
        $send(now()->subHours(3)->toIso8601String())->assertJsonPath('results.0.status', 'recorded');
    }

    public function test_the_reward_is_queued_with_the_unlock(): void
    {
        $player = $this->player();

        $this->unlock($player, 'core_business');

        $reward = PendingReward::where('user_id', $player->id)->sole();
        $this->assertSame('achievement', $reward->source);
        $this->assertSame([['type' => 'key', 'crate' => 'arffornia:streak', 'count' => 1]], $reward->contents);
        $this->assertSame('Au cœur du sujet', $reward->label['fr']);
    }

    public function test_a_team_achievement_reaches_every_member_with_a_notice(): void
    {
        $team = Team::create(['id' => 'team-1', 'name' => 'Brass', 'progression_id' => $this->player()->active_progression_id]);
        $actor = $this->player(['team_id' => $team->id]);
        $offline = $this->player(['team_id' => $team->id]);
        $outsider = $this->player();

        $this->unlock($actor, 'core_business', 1, ['team_id' => $team->id]);

        $this->assertTrue(UserAchievement::where(['user_id' => $offline->id, 'achievement_id' => 'arffornia:core_business'])->whereNull('notified_at')->exists());
        $this->assertFalse(UserAchievement::where('user_id', $outsider->id)->exists());
    }

    public function test_a_burst_pauses_the_player(): void
    {
        config(['achievements.burst_per_minute' => 2]);
        $player = $this->player();
        $this->unlock($player, 'some_assembly');
        $this->unlock($player, 'going_up');

        $response = $this->unlock($player, 'better_together');

        $response->assertJsonPath('results.0.reason', 'paused');
        $this->assertNotNull($player->fresh()->achievements_paused_at);
    }

    public function test_only_the_game_server_role_may_post_unlocks(): void
    {
        $this->asService('reward_service')->postJson('/api/achievements/unlocks', ['unlocks' => []])->assertForbidden();
    }

    public function test_notices_list_web_unlocks_until_acknowledged(): void
    {
        $player = $this->player(['best_streak' => 8]);
        app(\App\Achievements\WebEvaluator::class)->evaluate($player);

        $notices = $this->asService(self::GAME)->getJson("/api/achievements/notices/{$player->uuid}")->assertOk()->json('notices');
        // day_one too: every account is older than the public opening for now
        $this->assertSame(['arffornia:creature_of_habit', 'arffornia:day_one'], array_column($notices, 'achievement_id'));
        $this->asService(self::GAME)->postJson("/api/achievements/notices/{$player->uuid}/ack", ['ids' => array_column($notices, 'id')])->assertJsonPath('acknowledged', 2);

        $this->asService(self::GAME)->getJson("/api/achievements/notices/{$player->uuid}")->assertJsonPath('notices', []);
    }

    public function test_the_catalogue_answers_unchanged_for_the_current_version(): void
    {
        $full = $this->asService(self::GAME)->getJson('/api/achievements/catalogue')->assertOk();
        $version = $full->json('version');

        $this->assertCount(26, $full->json('achievements'));
        $this->asService(self::GAME)->getJson('/api/achievements/catalogue?since=' . $version)->assertJsonPath('unchanged', true);
    }

    public function test_progress_is_stored_for_the_wall(): void
    {
        $player = $this->player();

        $this->asService(self::GAME)->postJson('/api/achievements/progress', ['progress' => [
            ['player_uuid' => $player->uuid, 'achievement_id' => 'arffornia:never_sleeps', 'value' => 420],
        ]])->assertJsonPath('updated', 1);

        $this->assertSame(420, (int) DB::table('achievement_progress')->where('user_id', $player->id)->value('value'));
    }

    public function test_the_player_record_lists_active_unlocks_and_score(): void
    {
        $player = $this->player();
        $this->unlock($player, 'atom_smasher');

        $response = $this->asService(self::GAME)->getJson("/api/achievements/players/{$player->uuid}");

        $response->assertOk()->assertJsonPath('score', 10)->assertJsonPath('unlocks.0.achievement_id', 'arffornia:atom_smasher');
    }
}
