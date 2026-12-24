<?php

namespace Tests\Feature;

use App\Models\Progression;
use App\Models\Stage;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlayPageTest extends TestCase
{
    use RefreshDatabase;

    private const RELEASE = 'https://github.com/Arffornia/Arffornia_Launcher_V.5.2/releases/download/v1.0.0/';

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
        config(['site.private_beta' => true]);
        Http::preventStrayRequests();
    }

    public function test_each_system_gets_its_own_installer(): void
    {
        $files = ['A.dmg', 'A-arm64.dmg', 'A-arm64.dmg.blockmap', 'A.AppImage', 'A_amd64.deb', 'A-Setup.exe.blockmap', 'A-Setup.exe', 'latest.yml'];
        Http::fake(['api.github.com/*' => Http::response(['assets' => array_map(fn (string $file) => ['browser_download_url' => self::RELEASE.$file], $files)])]);

        $response = $this->get('/play')->assertOk();

        $response->assertSeeInOrder(array_map(fn (string $file) => 'href="'.self::RELEASE.$file.'"', ['A-Setup.exe', 'A_amd64.deb', 'A.AppImage', 'A-arm64.dmg', 'A.dmg']), false);
    }

    public function test_the_buttons_open_the_release_page_when_github_does_not_answer(): void
    {
        Http::fake(['api.github.com/*' => Http::failedConnection()]);

        $html = $this->get('/play')->assertOk()->getContent();

        $this->assertSame(5, substr_count($html, 'href="'.config('site.launcher_url').'"'));
    }

    public function test_the_windows_warning_is_explained_with_the_words_windows_uses(): void
    {
        Http::fake(['api.github.com/*' => Http::response([], 500)]);

        $this->withUnencryptedCookie('locale', 'fr')->get('/play')->assertSeeInOrder(['Informations complémentaires', 'Exécuter quand même']);
    }

    public function test_the_invitation_step_is_gone_once_the_server_is_public(): void
    {
        config(['site.private_beta' => false]);
        Http::fake(['api.github.com/*' => Http::response([], 500)]);

        $this->get('/play')->assertOk()->assertDontSee('id="invite"', false);
    }

    public function test_the_home_page_download_button_opens_the_play_page(): void
    {
        $this->get('/')->assertOk()->assertSee('href="'.route('play').'" class="ui-btn ui-btn--primary"', false)->assertSee(__('home.hero.private_beta'));
    }

    public function test_the_vote_page_promises_no_key_during_the_private_beta(): void
    {
        $this->actingAs(User::factory()->create());

        $this->withUnencryptedCookie('locale', 'en')->get('/vote')->assertOk()
            ->assertSee('Voting opens with the public server')
            ->assertDontSee('vote crate key')
            ->assertDontSee('vote.php?id=', false);
    }

    public function test_the_page_says_how_to_team_up_in_each_language(): void
    {
        Http::fake(['api.github.com/*' => Http::response([], 500)]);

        $this->withUnencryptedCookie('locale', 'en')->get('/play')->assertSee('id="team"', false)->assertSeeInOrder(['Play with a friend', '/tutorial', 'Join a friend']);
        $this->withUnencryptedCookie('locale', 'fr')->get('/play')->assertSeeInOrder(['Jouer avec un ami', '/tutorial', 'Rejoindre un ami']);
    }

    private function team(): Team
    {
        $progression = Progression::create(['max_stage_id' => Stage::firstOrFail()->id, 'completed_milestones' => []]);

        return Team::create(['id' => (string) Str::uuid(), 'name' => 'Crew', 'progression_id' => $progression->id]);
    }

    public function test_only_a_solo_player_is_pointed_to_it_from_their_own_profile(): void
    {
        Stage::factory()->create();
        $solo = User::factory()->create();
        $member = User::factory()->create(['team_id' => $this->team()->id]);
        $link = route('play').'#team';

        $this->actingAs($solo)->get('/profile')->assertSee($link, false);
        $this->actingAs($solo)->get("/profile/{$member->name}")->assertDontSee($link, false);
        $this->actingAs($member)->get('/profile')->assertDontSee($link, false);
        $this->actingAs($member)->get("/profile/{$solo->name}")->assertDontSee($link, false);
    }
}
