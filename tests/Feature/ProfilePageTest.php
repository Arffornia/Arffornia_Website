<?php

namespace Tests\Feature;

use App\Models\PendingReward;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\ApiTestCase;

class ProfilePageTest extends ApiTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 12:00:00');
        $this->player = $this->player(['name' => 'Gold', 'money' => 1234, 'progress_point' => 4321, 'role' => 'user,admin']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seen(int $minutesAgo, bool $showOnline = true): void
    {
        $this->player->forceFill(['last_connexion' => now()->subMinutes($minutesAgo), 'show_online' => $showOnline])->save();
    }

    public function test_the_banner_shows_the_name_roles_and_every_old_field(): void
    {
        $this->actingAs($this->player)->withUnencryptedCookie('locale', 'en')->get('/profile/Gold')
            ->assertOk()
            ->assertSee('data-profile-name>Gold<', false)
            ->assertSeeInOrder(['Player', 'Admin', 'Stage 1', 'Solo'])
            ->assertSeeInOrder(['Team', 'Plays solo', 'Working on', 'No goal picked', 'Joined', 'Money', '1,234', 'Progress points', '4,321']);
    }

    public function test_a_player_seen_minutes_ago_is_online(): void
    {
        $this->seen(3);

        $this->get('/profile/Gold')->assertSee('data-profile-online="true"', false);
    }

    public function test_a_player_seen_a_while_ago_is_offline(): void
    {
        $this->seen(30);

        $this->get('/profile/Gold')->assertSee('data-profile-online="false"', false);
    }

    public function test_hiding_online_hides_presence_from_others_but_not_from_the_owner_or_admins(): void
    {
        $this->seen(3, false);
        $admin = User::factory()->create(['role' => 'user,admin']);

        $this->withUnencryptedCookie('locale', 'en')->get('/profile/Gold')
            ->assertDontSee('data-profile-online', false)->assertDontSee('Last seen');
        $this->actingAs(User::factory()->create())->get('/profile/Gold')->assertDontSee('data-profile-online', false);
        $this->actingAs($this->player)->get('/profile/Gold')->assertSee('data-profile-online="true"', false);
        $this->actingAs($admin)->get('/profile/Gold')->assertSee('data-profile-online="true"', false);
    }

    public function test_the_word_about_todays_reward_is_for_the_owner_only(): void
    {
        $this->player->forceFill(['day_streak' => 3, 'last_streak_date' => '2026-11-30'])->save();

        $this->withUnencryptedCookie('locale', 'en')->get('/profile/Gold')->assertDontSee('See you tomorrow')->assertSee('claimed');
        $this->actingAs($this->player)->get('/profile/Gold')->assertSee('See you tomorrow');
    }

    public function test_hiding_online_also_hides_from_others_that_todays_reward_is_claimed(): void
    {
        $this->player->forceFill(['day_streak' => 3, 'last_streak_date' => '2026-11-30', 'show_online' => false])->save();

        $seenByOthers = $this->getJson('/api/profile/Gold/overview')->assertOk()->json('streak');
        $this->player->forceFill(['day_streak' => 2, 'last_streak_date' => '2026-11-29'])->save();
        $beforeTheClaim = $this->getJson('/api/profile/Gold/overview')->assertOk()->json('streak');

        $this->assertSame($beforeTheClaim['week'], $seenByOthers['week']);
        $this->assertSame([2, false], [$seenByOthers['day_streak'], $seenByOthers['today_claimed']]);
    }

    public function test_only_the_owner_gets_the_online_switch(): void
    {
        $this->actingAs($this->player)->get('/profile/Gold')
            ->assertSee('data-online-switch', false)
            ->assertSee(route('profile.online'), false);
        $this->actingAs(User::factory()->create())->get('/profile/Gold')->assertDontSee('data-online-switch', false);
    }

    public function test_the_online_switch_saves_and_stays_out_of_api_payloads(): void
    {
        $this->actingAs($this->player)->putJson('/profile/online', ['public' => false])->assertOk()->assertExactJson(['public' => false]);

        $this->assertFalse($this->player->fresh()->show_online);
        $this->assertArrayNotHasKey('show_online', $this->player->fresh()->toArray());
    }

    public function test_guests_cannot_change_the_online_switch(): void
    {
        $this->putJson('/profile/online', ['public' => false])->assertUnauthorized();
    }

    public function test_a_playtime_report_marks_the_player_as_seen(): void
    {
        $this->asService('progression_editor')->postJson('/api/players/playtime', ['player_uuid' => $this->player->uuid, 'day' => '2026-11-30', 'seconds' => 600]);

        $this->assertSame('2026-11-30 12:00:00', Carbon::parse($this->player->fresh()->last_connexion)->toDateTimeString());
    }

    public function test_the_keys_tile_counts_keys_waiting_in_game(): void
    {
        PendingReward::create(['user_id' => $this->player->id, 'status' => PendingReward::STATUS_PENDING, 'source' => PendingReward::SOURCE_STREAK,
            'contents' => [['type' => 'key', 'crate' => 'arffornia:streak', 'count' => 2], ['type' => 'key', 'crate' => 'arffornia:vote', 'count' => 1]]]);
        PendingReward::create(['user_id' => $this->player->id, 'status' => PendingReward::STATUS_CLAIMED, 'source' => PendingReward::SOURCE_STREAK,
            'contents' => [['type' => 'key', 'crate' => 'arffornia:streak', 'count' => 5]]]);

        $this->actingAs($this->player)->withUnencryptedCookie('locale', 'en')->get('/profile/Gold')->assertSeeInOrder(['Crate keys', '3', 'waiting in game']);
    }

    public function test_the_balance_and_the_keys_are_for_the_player_only(): void
    {
        $seenBy = function (?User $viewer) {
            $this->app['auth']->forgetGuards();
            $viewer === null ?: $this->actingAs($viewer);

            return $this->withUnencryptedCookie('locale', 'en')->get('/profile/Gold')->assertOk();
        };

        foreach ([null, User::factory()->create(), User::factory()->create(['role' => 'user,admin'])] as $viewer) {
            $seenBy($viewer)->assertDontSee('>Money<', false)->assertDontSee('1,234')->assertDontSee('Crate keys')->assertSee('4,321');
        }
        $seenBy($this->player)->assertSee('>Money<', false)->assertSee('1,234')->assertSee('Crate keys');
    }

    public function test_the_heatmap_shows_six_months_of_playtime(): void
    {
        DB::table('player_playtime')->insert([
            ['user_id' => $this->player->id, 'day' => '2026-11-30', 'seconds' => 9000],
            ['user_id' => $this->player->id, 'day' => '2026-11-29', 'seconds' => 600],
            ['user_id' => $this->player->id, 'day' => '2026-01-01', 'seconds' => 9000],
        ]);

        $content = $this->withUnencryptedCookie('locale', 'en')->get('/profile/Gold')->assertSee('Last 6 months · 2 days played')->getContent();

        $this->assertSame(1, substr_count($content, 'profile-heat__day--l3" title='));
        $this->assertSame(1, substr_count($content, 'profile-heat__day--l1" title='));
        $this->assertSame(26, substr_count($content, 'class="profile-heat__week"'));
    }

    public function test_a_private_progression_hides_activity_from_others(): void
    {
        $this->player->activeProgression->forceFill(['is_public' => false])->save();
        DB::table('player_playtime')->insert(['user_id' => $this->player->id, 'day' => '2026-11-30', 'seconds' => 9000]);

        $this->withUnencryptedCookie('locale', 'en')->get('/profile/Gold')
            ->assertDontSee('profile-heat', false)
            ->assertSee('This progression is private.');
        $this->actingAs($this->player)->get('/profile/Gold')->assertSee('profile-heat', false);
    }

    public function test_a_late_playtime_report_for_an_earlier_day_does_not_mark_the_player_as_seen(): void
    {
        $this->asService('progression_editor')->postJson('/api/players/playtime', ['player_uuid' => $this->player->uuid, 'day' => '2026-11-28', 'seconds' => 600])->assertOk();

        $this->assertNull($this->player->fresh()->last_connexion);
    }

    public function test_hiding_online_also_blanks_todays_heatmap_cell_for_others(): void
    {
        $this->player->forceFill(['show_online' => false])->save();
        DB::table('player_playtime')->insert(['user_id' => $this->player->id, 'day' => '2026-11-30', 'seconds' => 9000]);

        $this->get('/profile/Gold')->assertDontSee('profile-heat__day--l3" title=', false);
        $this->actingAs($this->player)->get('/profile/Gold')->assertSee('profile-heat__day--l3" title=', false);
    }

    public function test_role_labels_ignore_the_case_of_the_stored_roles(): void
    {
        $this->player->forceFill(['role' => 'User,admin'])->save();

        $this->withUnencryptedCookie('locale', 'en')->get('/profile/Gold')->assertSeeInOrder(['Player', 'Admin'])->assertDontSee('>User<', false);
    }
}
