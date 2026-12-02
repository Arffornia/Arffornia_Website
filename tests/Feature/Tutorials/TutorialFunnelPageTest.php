<?php

namespace Tests\Feature\Tutorials;

use App\Models\Stage;
use App\Models\User;
use App\Tutorials\TutorialFunnel;
use Database\Seeders\TutorialFunnelFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TutorialFunnelPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'user,admin']);
    }

    public function test_the_funnel_counts_each_player_once_per_step_from_the_fixture_events(): void
    {
        $this->seed(TutorialFunnelFixtureSeeder::class);

        $funnel = app(TutorialFunnel::class)->funnel('arffornia:new_player', 2);

        $this->assertSame(20, $funnel['started']);
        $this->assertSame(6, $funnel['completed']);
        $this->assertSame(1, $funnel['skipped_tutorial']);
        $this->assertSame(['pick_goal', 'place_generator', 'first_power', 'craft_plate', 'deliver'], array_column($funnel['steps'], 'step'));
        $this->assertSame([20, 18, 15, 9, 7], array_column($funnel['steps'], 'reached'));
        $this->assertSame([2, 3, 6, 2, 1], array_column($funnel['steps'], 'quit'));
    }

    public function test_the_median_time_of_a_step_ignores_skipped_runs(): void
    {
        $this->seed(TutorialFunnelFixtureSeeder::class);

        $steps = app(TutorialFunnel::class)->funnel('arffornia:new_player', 2)['steps'];

        $this->assertSame(34, $steps[0]['median_seconds']);
        $this->assertSame(2, $steps[3]['skipped']);
        $this->assertSame(5, $steps[3]['done']);
    }

    public function test_the_skip_rate_is_the_share_of_players_who_skipped_the_step(): void
    {
        $this->seed(TutorialFunnelFixtureSeeder::class);

        $craft = app(TutorialFunnel::class)->funnel('arffornia:new_player', 2)['steps'][3];

        $this->assertEqualsWithDelta(2 / 7, $craft['skip_rate'], 0.0001);
    }

    public function test_versions_are_listed_newest_first(): void
    {
        $this->seed(TutorialFunnelFixtureSeeder::class);

        $this->assertSame(['arffornia:new_player' => [2, 1]], app(TutorialFunnel::class)->versions());
    }

    public function test_an_admin_sees_the_funnel_in_both_languages(): void
    {
        $this->seed(TutorialFunnelFixtureSeeder::class);

        $this->actingAs($this->admin())->withUnencryptedCookie('locale', 'en')->get('/admin/tutorials')
            ->assertOk()->assertSee('Tutorial funnel')->assertSee('place_generator')->assertSee('Quit here');
        $this->actingAs($this->admin())->withUnencryptedCookie('locale', 'fr')->get('/admin/tutorials')
            ->assertOk()->assertSee('Entonnoir des tutoriels')->assertSee('place_generator')->assertSee('Abandon ici');
    }

    public function test_the_page_shows_the_selected_version(): void
    {
        $this->seed(TutorialFunnelFixtureSeeder::class);

        $this->actingAs($this->admin())->get('/admin/tutorials?tutorial=arffornia:new_player&version=1')
            ->assertOk()->assertSee('data-stat="started"', false);
    }

    public function test_an_empty_database_shows_an_empty_state(): void
    {
        $this->actingAs($this->admin())->withUnencryptedCookie('locale', 'en')->get('/admin/tutorials')->assertOk()->assertSee('No tutorial events yet');
    }

    public function test_a_player_who_is_not_an_admin_gets_403(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))->get('/admin/tutorials')->assertForbidden();
    }

    public function test_an_anonymous_visitor_is_sent_to_log_in(): void
    {
        $this->get('/admin/tutorials')->assertRedirect();
    }

    public function test_the_privacy_page_says_how_long_tutorial_progress_is_kept(): void
    {
        $this->withUnencryptedCookie('locale', 'en')->get('/privacy')->assertOk()->assertSee('Tutorial progress')->assertSee('Kept 365 days');
        $this->withUnencryptedCookie('locale', 'fr')->get('/privacy')->assertOk()->assertSee('Progression dans les tutoriels')->assertSee('Conservée 365 jours');
    }
}
