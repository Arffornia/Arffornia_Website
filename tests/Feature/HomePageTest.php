<?php

namespace Tests\Feature;

use App\Models\News;
use App\Models\Progression;
use App\Models\Stage;
use App\Models\User;
use App\Progression\ProgressionStateService;
use App\Progression\SnapshotStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
    }

    public static function playerCounts(): array
    {
        return ['no players' => [0], 'one player' => [1], 'three players' => [3], 'more than three players' => [5]];
    }

    #[DataProvider('playerCounts')]
    public function test_the_score_podium_shows_at_most_the_three_best_players(int $count): void
    {
        // Arrange
        $players = User::factory($count)->sequence(fn ($sequence) => ['progress_point' => 100 * ($sequence->index + 1)])->create();

        // Act
        $html = $this->get('/')->assertOk()->getContent();

        // Assert
        $start = strpos($html, 'data-board="score"');
        $board = $start === false ? '' : substr($html, $start, strpos($html, 'home-streaks') - $start);
        $shown = $players->sortByDesc('progress_point')->take(3)->pluck('name')->sort()->values()->all();
        preg_match_all('/data-podium-name>([^<]+)</', $board, $names);
        $this->assertSame($shown, collect($names[1])->map(fn ($name) => html_entity_decode($name, ENT_QUOTES))->sort()->values()->all());
    }

    public function test_a_player_who_left_the_rankings_is_on_no_board(): void
    {
        // Arrange
        User::factory()->create(['name' => 'Visible', 'progress_point' => 10, 'best_streak' => 3, 'day_streak' => 3]);
        User::factory()->create(['name' => 'Hidden', 'progress_point' => 999, 'best_streak' => 9, 'day_streak' => 9, 'show_in_rankings' => false]);

        // Act
        $response = $this->get('/');

        // Assert
        $response->assertOk()->assertSee('Visible')->assertDontSee('Hidden');
    }

    public function test_the_milestone_and_delivery_boards_count_what_each_player_did_themselves(): void
    {
        // Arrange
        app(SnapshotStore::class)->publish([
            'schema_version' => 1,
            'stages' => [['number' => 1, 'threshold' => 0.8, 'module' => []]],
            'milestones' => array_map(fn (string $key) => ['key' => $key, 'graph' => 'test', 'stage' => 1, 'requires' => []], ['a', 'b', 'c']),
        ], null, null);
        $progression = Progression::create(['max_stage_id' => Stage::first()->id, 'completed_milestones' => []]);
        $alice = User::factory()->create(['name' => 'Alice', 'progress_point' => 0]);
        $bob = User::factory()->create(['name' => 'Bob', 'progress_point' => 0]);
        DB::table('progression_milestones')->insert([
            ['progression_id' => $progression->id, 'milestone_key' => 'a', 'completed_at' => now(), 'completed_by' => $alice->uuid],
            ['progression_id' => $progression->id, 'milestone_key' => 'b', 'completed_at' => now(), 'completed_by' => $alice->uuid],
            ['progression_id' => $progression->id, 'milestone_key' => 'c', 'completed_at' => now(), 'completed_by' => $bob->uuid],
        ]);
        DB::table('progression_events')->insert([
            ['progression_id' => $progression->id, 'type' => ProgressionStateService::EVENT_MODULE, 'event_id' => 'e1', 'actor' => $bob->uuid, 'payload' => json_encode(['item' => 'x', 'count' => 6400]), 'occurred_at' => now()],
            ['progression_id' => $progression->id, 'type' => ProgressionStateService::EVENT_MODULE, 'event_id' => 'e2', 'actor' => $bob->uuid, 'payload' => json_encode(['item' => 'y', 'count' => 6]), 'occurred_at' => now()],
        ]);

        // Act
        $response = $this->withUnencryptedCookie('locale', 'en')->get('/');

        // Assert
        $response->assertSeeInOrder(['data-board="milestones"', 'Alice', '2 milestones', 'data-board="deliveries"', 'Bob', '6,406 items'], false);
    }

    public function test_the_stats_come_from_the_pack_and_the_progression_tables(): void
    {
        // Arrange
        Stage::factory(2)->create();

        // Act
        $response = $this->withUnencryptedCookie('locale', 'en')->get('/');

        // Assert
        $packCount = json_decode(file_get_contents(resource_path('mods.json')), true)['pack_count'];
        $response->assertSeeInOrder(['Mods', (string) $packCount, 'in the pack', 'Stages', '3'], false);
    }

    public function test_one_stage_and_one_milestone_are_written_in_the_singular(): void
    {
        app(SnapshotStore::class)->publish([
            'schema_version' => 1,
            'stages' => [['number' => 1, 'threshold' => 0.8, 'module' => []]],
            'milestones' => [['key' => 'a', 'graph' => 'test', 'stage' => 1, 'requires' => []]],
        ], null, null);

        $html = $this->withUnencryptedCookie('locale', 'fr')->get('/')->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/\b1(<\/b>)?(<span>|\s)*(étapes|jalons|arbres)\b/u', $html);
    }

    public function test_the_online_tile_says_so_when_the_server_status_is_unknown(): void
    {
        config(['site.minecraft_status_address' => null]);

        $this->withUnencryptedCookie('locale', 'en')->get('/')->assertSee('server status unavailable');
    }

    public function test_news_are_shown_in_the_visitor_language(): void
    {
        // Arrange
        News::factory()->create(['title' => 'Season news', 'title_fr' => 'Nouvelles de saison', 'content' => '<p>Hello <b>all</b></p>', 'content_fr' => '<p>Bonjour</p>']);

        // Act
        $french = $this->withUnencryptedCookie('locale', 'fr')->get('/');

        // Assert
        $french->assertSee('Nouvelles de saison')->assertSee('Bonjour')->assertDontSee('Season news');
    }

    public function test_the_hero_serves_sized_stills_and_leaves_the_loop_to_the_script(): void
    {
        $response = $this->get('/');
        $v = '?v='.config('site.hero_version');
        preg_match('/data-scenes="([^"]+)"/', $response->getContent(), $m);
        $scene = json_decode(html_entity_decode($m[1]), true)[0];

        $response->assertSee("/wide-1920.webp{$v} 1920w", false)
            ->assertSee('<video class="home-hero__video" muted loop playsinline preload="none"', false);
        $this->assertStringContainsString("/wide-3840.webp{$v} 3840w", $scene['wide']['dark']);
        $this->assertStringContainsString("/tall-832.webp{$v} 832w", $scene['tall']['dark']);
        $this->assertStringContainsString("/day/wide-1920.webp{$v} 1920w", $scene['wide']['light']);
        $this->assertStringContainsString("/day/tall-832.webp{$v} 832w", $scene['tall']['light']);
    }

    public function test_every_hero_scene_has_its_loops_and_stills_on_disk(): void
    {
        foreach (config('site.hero_scenes') as $key) {
            foreach (config('site.hero_widths') as $layout => $widths) {
                foreach ($widths as $width) {
                    foreach (['webm', 'mp4', 'webp'] as $ext) {
                        $this->assertFileExists(public_path("images/hero/{$key}/{$layout}-{$width}.{$ext}"));
                        $this->assertFileExists(public_path("images/hero/{$key}/day/{$layout}-{$width}.{$ext}"));
                    }
                }
            }
        }
    }

    public function test_the_tree_section_lists_the_published_stages_with_their_first_milestones(): void
    {
        $milestone = fn (string $key, int $stage, string $en, string $fr) => ['key' => $key, 'graph' => 'test', 'stage' => $stage, 'requires' => [], 'title' => ['en' => $en, 'fr' => $fr]];
        app(SnapshotStore::class)->publish([
            'schema_version' => 1,
            'stages' => [['number' => 2, 'threshold' => 0.8, 'module' => []], ['number' => 1, 'threshold' => 0.8, 'module' => []]],
            'milestones' => [$milestone('a', 1, 'First power', 'Première énergie'), $milestone('b', 1, 'Water power', 'La force de l’eau'), $milestone('c', 2, 'Copper veins', 'Veines de cuivre')],
        ], null, null);

        $html = $this->withUnencryptedCookie('locale', 'fr')->get('/')->assertSeeInOrder(['home-tree__stages', 'Étape 1', '2 jalons', 'Première énergie', 'Étape 2', '1 jalon', 'Veines de cuivre'], false)->getContent();

        $this->assertStringNotContainsString('Étape 3', $html);
    }

    public function test_the_private_beta_line_links_to_how_to_get_an_invitation(): void
    {
        config(['site.private_beta' => true]);

        $this->withUnencryptedCookie('locale', 'en')->get('/')->assertSeeInOrder(['you need an invitation', 'href="'.route('play').'"', 'How to get one'], false);
    }
}
