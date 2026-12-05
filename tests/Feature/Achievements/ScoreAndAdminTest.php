<?php

namespace Tests\Feature\Achievements;

use App\Achievements\AchievementCatalogue;
use App\Achievements\BackfillService;
use App\Achievements\BadgeService;
use App\Achievements\RarityService;
use App\Achievements\UnlockService;
use App\Achievements\WebEvaluator;
use App\Models\Achievement;
use App\Models\PendingReward;
use App\Models\UserAchievement;
use Illuminate\Support\Facades\DB;

class ScoreAndAdminTest extends AchievementTestCase
{
    public function test_the_score_adds_tier_points(): void
    {
        $player = $this->player();

        foreach ([['some_assembly', 1], ['core_business', 1], ['atom_smasher', 1], ['goal_getter', 1]] as [$name, $level]) {
            $this->unlock($player, $name, $level);
        }

        $this->assertSame(1 + 3 + 10 + 1, (int) DB::table('user_achievement_scores')->where('user_id', $player->id)->value('score'));
    }

    public function test_a_revoke_removes_the_points_and_keeps_the_delivered_reward(): void
    {
        $player = $this->player();
        $this->unlock($player, 'core_business');
        PendingReward::where('user_id', $player->id)->update(['status' => PendingReward::STATUS_CLAIMED]);

        app(UnlockService::class)->revoke($player, 'arffornia:core_business', 1, 'mistake', 'admin');

        $this->assertSame(0, (int) DB::table('user_achievement_scores')->where('user_id', $player->id)->value('score'));
        $this->assertSame(1, PendingReward::where('user_id', $player->id)->count());
        $this->assertSame(1, DB::table('achievement_audit')->where('action', 'revoke')->count());
    }

    public function test_ties_go_to_whoever_reached_the_score_first(): void
    {
        $late = $this->player(['name' => 'Late']);
        $early = $this->player(['name' => 'Early']);
        $unlocks = app(UnlockService::class);
        $unlocks->grant($late, $this->doc('some_assembly'), 1, 'game', now()->subDay());
        $unlocks->grant($early, $this->doc('some_assembly'), 1, 'game', now()->subDays(2));

        $names = app(BadgeService::class)->scoreboard(10)->map(fn ($row) => $row['user']->name)->all();

        $this->assertSame(['Early', 'Late'], $names);
    }

    public function test_private_walls_leave_the_scoreboard_badge_pages_and_api(): void
    {
        $hidden = $this->player(['show_badges' => false, 'name' => 'Shy']);
        app(UnlockService::class)->grant($hidden, $this->doc('some_assembly'), 1, 'game', now());

        $this->assertSame([], app(BadgeService::class)->scoreboard(10)->all());
        $this->assertNull(app(BadgeService::class)->page('arffornia:some_assembly', null)['first']);
        $this->getJson("/api/players/{$hidden->uuid}/badges")->assertForbidden();
    }

    public function test_backfill_dry_run_matches_the_real_run_and_grants_no_reward(): void
    {
        $voters = [$this->player(), $this->player()];
        foreach ($voters as $voter) {
            DB::table('votes')->insert(['user_id' => $voter->id, 'site' => 'test', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->player();
        $doc = $this->doc('civic_duty');

        $dry = count(app(BackfillService::class)->candidates($doc));
        $run = app(BackfillService::class)->run($doc, 'test');

        $this->assertSame(2, $dry);
        $this->assertSame($dry, $run['levels']);
        $this->assertSame(2, UserAchievement::where('source', 'backfill')->count());
        $this->assertSame(0, PendingReward::count());
    }

    public function test_milestone_backfill_dates_each_level_by_the_player_own_completions(): void
    {
        $player = $this->player();
        for ($i = 0; $i < 10; $i++) {
            DB::table('progression_milestones')->insert(['progression_id' => $player->active_progression_id, 'milestone_key' => "m{$i}",
                'completed_at' => now()->subDays(20 - $i), 'completed_by' => $player->uuid]);
        }

        app(BackfillService::class)->run($this->doc('goal_getter'), 'test');

        $unlock = UserAchievement::where(['user_id' => $player->id, 'achievement_id' => 'arffornia:goal_getter'])->sole();
        $this->assertSame(now()->subDays(11)->toDateString(), $unlock->unlocked_at->toDateString());
    }

    public function test_rarity_is_hidden_under_the_minimum_of_eligible_players(): void
    {
        $player = $this->player();
        DB::table('player_playtime')->insert(['user_id' => $player->id, 'day' => now()->toDateString(), 'seconds' => 4000]);
        app(UnlockService::class)->grant($player, $this->doc('some_assembly'), 1, 'game', now());

        app(RarityService::class)->compute();

        $this->assertNull(app(RarityService::class)->share('arffornia:some_assembly', 1));
    }

    public function test_rarity_shares_count_eligible_players_once_there_are_enough(): void
    {
        config(['achievements.rarity_min_eligible' => 2]);
        [$a, $b] = [$this->player(), $this->player()];
        foreach ([$a, $b] as $p) {
            DB::table('player_playtime')->insert(['user_id' => $p->id, 'day' => now()->toDateString(), 'seconds' => 4000]);
        }
        app(UnlockService::class)->grant($a, $this->doc('some_assembly'), 1, 'game', now());

        app(RarityService::class)->compute();

        $this->assertSame(0.5, app(RarityService::class)->share('arffornia:some_assembly', 1));
    }

    public function test_a_vote_unlocks_the_civic_duty_badge(): void
    {
        // NuVotifier names are at most 16 characters, factory names can be longer
        $player = $this->player(['name' => 'Voter']);

        $this->asService('nuvotifier_service')->postJson('/api/vote/nuvotifier', ['username' => $player->name, 'service_name' => 'test'])->assertOk();

        $this->assertTrue(UserAchievement::where(['user_id' => $player->id, 'achievement_id' => 'arffornia:civic_duty'])->exists());
    }

    public function test_a_staff_role_earns_the_staff_badge_and_a_player_does_not(): void
    {
        // Arrange
        $staff = $this->player(['name' => 'Moderator', 'role' => 'user,team_editor']);
        $player = $this->player(['name' => 'Regular']);

        // Act
        app(WebEvaluator::class)->evaluate($staff, 'role_held');
        app(WebEvaluator::class)->evaluate($player, 'role_held');

        // Assert
        $this->assertSame(['Moderator'], UserAchievement::where('achievement_id', 'arffornia:staff')->get()->map(fn ($u) => $u->user->name)->all());
    }

    public function test_the_default_showcase_puts_the_highest_tier_first_then_the_most_recent(): void
    {
        // Arrange
        $player = $this->player();
        $unlocks = app(UnlockService::class);
        $unlocks->grant($player, $this->doc('some_assembly'), 1, 'game', now()->subDays(3));
        $unlocks->grant($player, $this->doc('atom_smasher'), 1, 'game', now()->subDays(5));
        $unlocks->grant($player, $this->doc('better_together'), 1, 'game', now()->subDay());
        $unlocks->grant($player, $this->doc('regular'), 1, 'game', now()->subDays(4));

        // Act
        $showcase = app(BadgeService::class)->showcase($player);

        // Assert
        $this->assertSame(['arffornia:atom_smasher', 'arffornia:regular', 'arffornia:better_together'], array_column($showcase, 'id'));
    }

    public function test_an_admin_grants_with_a_reason_and_the_audit_keeps_it(): void
    {
        $admin = $this->player(['role' => 'user,admin']);
        $player = $this->player(['name' => 'Builder']);

        $this->actingAs($admin)->post('/admin/achievements/arffornia:architects_choice/grant', ['player' => 'Builder', 'reason' => 'Featured build'])->assertRedirect();

        $this->assertTrue(UserAchievement::where(['user_id' => $player->id, 'source' => 'admin'])->exists());
        $this->assertSame('Featured build', DB::table('achievement_audit')->where('action', 'grant')->value('reason'));
        $this->assertSame(1, PendingReward::where('user_id', $player->id)->count());
    }

    public function test_event_results_grant_the_winner_badge(): void
    {
        $admin = $this->player(['role' => 'user,admin']);
        $winner = $this->player(['name' => 'Winner']);

        $this->actingAs($admin)->post('/admin/achievements/events', ['winner' => 'arffornia:champion', 'winners' => "Winner\nNobody", 'reason' => 'Build contest'])
            ->assertSessionHas('toasts', fn (array $toasts) => array_column($toasts, 'type') === ['success', 'error'] && str_contains($toasts[1]['message'], 'Nobody'));

        $this->assertTrue(UserAchievement::where(['user_id' => $winner->id, 'achievement_id' => 'arffornia:champion'])->exists());
    }

    public function test_publishing_refuses_a_document_with_lint_errors(): void
    {
        $admin = $this->player(['role' => 'user,admin']);
        $this->actingAs($admin)->post('/admin/achievements', ['document' => json_encode($this->document(['visibility' => 'hidden']))]);

        $this->actingAs($admin)->post('/admin/achievements/arffornia:test_badge/publish')->assertSessionHasErrors('document');

        $this->assertSame(Achievement::DRAFT, Achievement::find('arffornia:test_badge')->status);
    }

    public function test_an_admin_cannot_grant_a_draft(): void
    {
        $admin = $this->player(['role' => 'user,admin']);
        $this->player(['name' => 'Builder']);
        app(AchievementCatalogue::class)->save($this->document(), 'test');

        $this->actingAs($admin)->post('/admin/achievements/arffornia:test_badge/grant', ['player' => 'Builder', 'reason' => 'try'])->assertSessionHasErrors('player');

        $this->assertSame(0, UserAchievement::count());
    }

    public function test_a_service_token_reads_a_wall_as_a_visitor(): void
    {
        $player = $this->player();

        $this->asService(self::GAME)->getJson("/api/players/{$player->uuid}/badges")->assertOk();
        $this->asService(self::GAME)->getJson('/api/badges/arffornia:goal_getter')->assertOk();
    }

    public function test_the_admin_pages_render_for_admins_only(): void
    {
        $admin = $this->player(['role' => 'user,admin']);

        foreach (['/admin/achievements', '/admin/achievements/create', '/admin/achievements/events', '/admin/achievements/arffornia:goal_getter', '/admin/achievements/arffornia:goal_getter/edit'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        $this->actingAs($this->player())->get('/admin/achievements')->assertForbidden();
    }

    public function test_the_public_pages_render_and_secret_badges_stay_hidden(): void
    {
        $this->get('/badges')->assertOk()->assertSee('Goal Getter')->assertDontSee('Let Them Eat Cake');
        $this->get('/badges/scoreboard')->assertOk();
        $this->get('/badges/arffornia:goal_getter')->assertOk();
        $this->get('/badges/arffornia:eat_cake')->assertNotFound();
    }

    public function test_the_showcase_keeps_only_held_badges(): void
    {
        $player = $this->player();
        app(UnlockService::class)->grant($player, $this->doc('some_assembly'), 1, 'game', now());

        $this->actingAs($player)->putJson('/profile/badges/showcase', ['ids' => ['arffornia:some_assembly', 'arffornia:champion']])
            ->assertJsonPath('ids', ['arffornia:some_assembly']);
    }

    public function test_the_profile_shows_the_wall_and_hides_it_when_private(): void
    {
        $player = $this->player(['name' => 'Walled']);
        app(UnlockService::class)->grant($player, $this->doc('some_assembly'), 1, 'game', now());

        $this->get('/profile/Walled')->assertOk()->assertSee('data-badge-wall', false);
        $player->forceFill(['show_badges' => false])->save();
        $this->get('/profile/Walled')->assertSee(__('badges.wall.private'));
    }
}
