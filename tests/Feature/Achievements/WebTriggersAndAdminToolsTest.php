<?php

namespace Tests\Feature\Achievements;

use App\Achievements\UnlockService;
use App\Models\PendingReward;
use App\Models\UserAchievement;
use App\Services\HomeService;
use App\Services\RewardService;
use Illuminate\Support\Facades\DB;

class WebTriggersAndAdminToolsTest extends AchievementTestCase
{
    private function holders(string $name): array
    {
        return UserAchievement::where('achievement_id', 'arffornia:'.$name)->active()->get()->map(fn ($u) => $u->user->name)->sort()->values()->all();
    }

    public function test_the_daily_connection_that_reaches_a_seven_day_streak_unlocks_creature_of_habit(): void
    {
        // Arrange
        $player = $this->player(['name' => 'Habit', 'day_streak' => 6, 'best_streak' => 6, 'last_streak_date' => now(config('rewards.streak.timezone'))->subDay()->toDateString()]);

        // Act
        app(RewardService::class)->recordDailyConnection($player);

        // Assert
        $this->assertSame(['Habit'], $this->holders('creature_of_habit'));
    }

    public function test_a_streak_short_of_the_target_unlocks_nothing(): void
    {
        $player = $this->player(['day_streak' => 2, 'best_streak' => 2, 'last_streak_date' => now(config('rewards.streak.timezone'))->subDay()->toDateString()]);

        app(RewardService::class)->recordDailyConnection($player);

        $this->assertSame([], $this->holders('creature_of_habit'));
    }

    public function test_day_one_goes_to_accounts_created_before_the_public_opening_only(): void
    {
        // Arrange
        $this->travelTo('2027-01-20 12:00:00');
        $founder = $this->player(['name' => 'Founder', 'created_at' => '2026-12-01 10:00:00', 'last_streak_date' => null]);
        $late = $this->player(['name' => 'Late', 'created_at' => '2027-02-02 10:00:00', 'last_streak_date' => null]);

        // Act
        app(RewardService::class)->recordDailyConnection($founder);
        app(RewardService::class)->recordDailyConnection($late);

        // Assert
        $this->assertSame(['Founder'], $this->holders('day_one'));
    }

    public function test_day_one_is_not_granted_after_its_window(): void
    {
        $this->travelTo('2027-03-01 12:00:00');
        $founder = $this->player(['created_at' => '2026-12-01 10:00:00', 'last_streak_date' => null]);

        app(RewardService::class)->recordDailyConnection($founder);

        $this->assertSame([], $this->holders('day_one'));
    }

    public function test_event_results_give_the_participation_badge_to_participants_and_winners(): void
    {
        // Arrange
        $admin = $this->player(['role' => 'user,admin']);
        foreach (['Alice', 'Bob', 'Carol'] as $name) {
            $this->player(['name' => $name]);
        }

        // Act
        $this->actingAs($admin)->post('/admin/achievements/events', [
            'participation' => 'arffornia:event_goer', 'participants' => "Alice\nBob", 'winner' => 'arffornia:champion', 'winners' => 'Carol', 'reason' => 'Build contest',
        ])->assertRedirect();

        // Assert
        $this->assertSame(['Alice', 'Bob', 'Carol'], $this->holders('event_goer'));
        $this->assertSame(['Carol'], $this->holders('champion'));
    }

    public function test_the_winner_reward_is_queued_in_the_same_grant(): void
    {
        $admin = $this->player(['role' => 'user,admin']);
        $winner = $this->player(['name' => 'Carol']);

        $this->actingAs($admin)->post('/admin/achievements/events', ['winner' => 'arffornia:champion', 'winners' => 'Carol', 'reason' => 'Build contest']);

        $this->assertSame('arffornia:legendary', PendingReward::where('user_id', $winner->id)->sole()->contents[0]['crate']);
    }

    public function test_the_tour_badge_carries_no_reward_because_the_tour_already_gives_the_key(): void
    {
        $player = $this->player();

        $this->unlock($player, 'liftoff')->assertOk();

        $this->assertSame(['arffornia:liftoff'], UserAchievement::where('user_id', $player->id)->pluck('achievement_id')->all());
        $this->assertSame(0, PendingReward::where('user_id', $player->id)->count());
    }

    public function test_a_private_wall_leaves_the_achievements_podium_slide(): void
    {
        // Arrange
        $shown = $this->player(['name' => 'Shown']);
        $shy = $this->player(['name' => 'Shy', 'show_badges' => false]);
        $unlocks = app(UnlockService::class);
        $unlocks->grant($shown, $this->doc('some_assembly'), 1, 'game', now());
        $unlocks->grant($shy, $this->doc('atom_smasher'), 1, 'game', now());

        // Act
        $boards = collect(app(HomeService::class)->rankings()['boards'])->keyBy('key');

        // Assert
        $this->assertSame(['Shown'], array_column($boards['achievements']['entries'], 'name'));
    }

    public function test_the_achievements_board_is_the_fifth_podium_board(): void
    {
        $boards = app(HomeService::class)->rankings()['boards'];

        $this->assertSame(['milestones', 'score', 'streak', 'deliveries', 'achievements'], array_column($boards, 'key'));
    }

    public function test_the_admin_dry_run_counts_without_granting_and_the_run_grants_the_same(): void
    {
        // Arrange
        $admin = $this->player(['role' => 'user,admin']);
        foreach ([$this->player(['name' => 'VoterA']), $this->player(['name' => 'VoterB'])] as $voter) {
            DB::table('votes')->insert(['user_id' => $voter->id, 'site' => 'test', 'created_at' => now(), 'updated_at' => now()]);
        }

        // Act
        $this->actingAs($admin)->post('/admin/achievements/arffornia:civic_duty/backfill', ['dry_run' => '1'])
            ->assertSessionHas('dry_run', fn (array $dry) => $dry['players'] === 2 && $dry['levels'] === 2);
        $grantedByDryRun = UserAchievement::count();
        $this->actingAs($admin)->post('/admin/achievements/arffornia:civic_duty/backfill')->assertRedirect();

        // Assert
        $this->assertSame([0, ['VoterA', 'VoterB']], [$grantedByDryRun, $this->holders('civic_duty')]);
    }

    public function test_an_admin_revoke_needs_a_reason_is_logged_and_leaves_the_wall(): void
    {
        // Arrange
        $admin = $this->player(['role' => 'user,admin']);
        $player = $this->player(['name' => 'Cheater']);
        app(UnlockService::class)->grant($player, $this->doc('some_assembly'), 1, 'game', now());

        // Act
        $this->actingAs($admin)->post('/admin/achievements/arffornia:some_assembly/revoke', ['player' => 'Cheater'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post('/admin/achievements/arffornia:some_assembly/revoke', ['player' => 'Cheater', 'reason' => 'Duped blocks'])->assertRedirect();

        // Assert
        $this->assertSame([[], 'Duped blocks'], [$this->holders('some_assembly'), DB::table('achievement_audit')->where('action', 'revoke')->value('reason')]);
        $this->getJson("/api/players/{$player->uuid}/badges")->assertOk()->assertJsonPath('earned', 0);
    }

    public function test_the_admin_stats_page_shows_holders_of_each_level(): void
    {
        $admin = $this->player(['role' => 'user,admin']);
        app(UnlockService::class)->grant($this->player(['name' => 'Holder']), $this->doc('some_assembly'), 1, 'game', now());

        $this->actingAs($admin)->get('/admin/achievements/arffornia:some_assembly')->assertOk()->assertSee('Holder');
    }
}
