<?php

namespace Tests\Feature\Progression;

use App\Models\Progression;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * GET /api/profile/{name}/overview, read by the launcher's profile page: the blocks of the website profile with the
 * same filtering for the viewer.
 *
 * Seed: stage 1 has a..e and a module of 4 steel casings, stage 2 has f. Gold completed a; played 2 h 30 today.
 */
class ProfileOverviewApiTest extends ProgressionTestCase
{
    private const STEEL = 'mekanism:steel_casing';

    private User $gold;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 12:00:00');
        $this->stage->update(['module' => [['item' => self::STEEL, 'count' => 4]]]);
        foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
            $this->milestone(['name' => $name]);
        }
        $this->milestone(['name' => 'f', 'stage_id' => $this->stage(2)->id]);
        $this->publish()->assertCreated();

        $this->gold = $this->player(['name' => 'Gold', 'money' => 1234, 'progress_point' => 4321, 'role' => 'User,admin']);
        $this->sendEvents($this->gold->active_progression_id, [[...$this->completed('evt-gold-1', 'arffornia/a'), 'actor' => $this->gold->uuid]])->assertOk();
        DB::table('player_playtime')->insert(['user_id' => $this->gold->id, 'day' => '2026-11-30', 'seconds' => 9000]);
        $this->gold->forceFill(['last_connexion' => now()->subMinutes(3)])->save();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function overview(string $locale = 'en')
    {
        return $this->getJson('/api/profile/Gold/overview', ['Accept-Language' => $locale]);
    }

    private function hideProgression(): void
    {
        Progression::whereKey($this->gold->active_progression_id)->update(['is_public' => false]);
    }

    public function test_an_unknown_player_is_not_found(): void
    {
        $this->getJson('/api/profile/Nobody/overview')->assertNotFound();
    }

    public function test_a_guest_gets_every_block_of_the_public_profile(): void
    {
        $response = $this->overview();

        $response->assertOk()
            ->assertJsonPath('name', 'Gold')
            ->assertJsonPath('roles', [['key' => 'user', 'label' => 'Player'], ['key' => 'admin', 'label' => 'Admin']])
            ->assertJsonPath('team', null)
            ->assertJsonMissingPath('money')
            ->assertJsonMissingPath('keys_waiting')
            ->assertJsonPath('progress_points', 4321)
            ->assertJsonPath('online', true)
            ->assertJsonPath('stage', 1)
            ->assertJsonPath('stage_total', 2)
            ->assertJsonPath('streak.week.0.today', true)
            ->assertJsonPath('heatmap.days_played', 1)
            ->assertJsonPath('module.required', 4)
            ->assertJsonPath('module.items.0.name', 'Steel Casing')
            ->assertJsonPath('next.0.key', 'arffornia/b')
            ->assertJsonPath('recent.0.type', 'milestone_completed')
            ->assertJsonPath('recent.0.title', 'a')
            ->assertJsonPath('badges.private', false)
            ->assertJsonStructure([
                'uuid', 'joined_at', 'last_seen', 'objective',
                'streak' => ['day_streak', 'best_streak', 'today_claimed', 'week' => [['day', 'date', 'done', 'today', 'icon', 'short', 'title']]],
                'heatmap' => ['weeks'],
                'next' => [['title', 'stage', 'icon', 'items', 'targeted']],
                'badges' => ['score', 'earned', 'categories', 'showcase', 'rarity_min_eligible'],
            ]);
        $this->assertCount(26, $response->json('heatmap.weeks'));
    }

    public function test_the_balance_and_the_keys_are_for_the_player_and_the_game_server_only(): void
    {
        foreach ([$this->player(), $this->player(['role' => 'user,admin'])] as $other) {
            Sanctum::actingAs($other);
            $this->overview()->assertOk()->assertJsonMissingPath('money')->assertJsonMissingPath('keys_waiting');
        }

        Sanctum::actingAs($this->gold);
        $this->overview()->assertJsonPath('money', 1234)->assertJsonPath('keys_waiting', 0);

        $this->asService('reward_service')->getJson('/api/profile/Gold/overview')->assertOk()
            ->assertJsonPath('money', 1234)->assertJsonPath('keys_waiting', 0)->assertJsonPath('is_owner', false);
    }

    public function test_labels_follow_the_requested_locale(): void
    {
        $this->overview('fr')->assertJsonPath('roles.0.label', 'Joueur');
    }

    public function test_a_private_progression_hides_progress_and_activity_from_guests_but_not_from_the_owner(): void
    {
        $this->hideProgression();

        $this->overview()
            ->assertJsonPath('progress_visible', false)
            ->assertJsonPath('stage', null)
            ->assertJsonPath('objective', null)
            ->assertJsonPath('heatmap', null)
            ->assertJsonPath('module', null)
            ->assertJsonPath('next', [])
            ->assertJsonPath('recent', []);

        Sanctum::actingAs($this->gold);
        $this->overview()->assertJsonPath('progress_visible', true)->assertJsonPath('is_owner', true)->assertJsonPath('heatmap.days_played', 1);
    }

    public function test_a_hidden_presence_stays_out_of_the_payload_for_others(): void
    {
        $this->gold->forceFill(['show_online' => false])->save();

        $response = $this->overview()
            ->assertJsonPath('presence_visible', false)
            ->assertJsonPath('online', false)
            ->assertJsonPath('last_seen', null)
            ->assertJsonPath('heatmap.days_played', 0)
            ->assertJsonMissingPath('show_online');

        $this->assertStringNotContainsString('show_online', $response->getContent());
    }

    public function test_private_badges_stay_private_for_others(): void
    {
        $this->gold->forceFill(['show_badges' => false])->save();

        $this->overview()->assertJsonPath('badges.private', true)->assertJsonMissingPath('badges.categories');

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->overview()->assertJsonPath('badges.private', false);
    }
}
