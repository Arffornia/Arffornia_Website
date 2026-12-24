<?php

namespace Tests\Feature\Opening;

use App\Cosmetics\Wardrobe;
use App\Models\Cosmetic;
use App\Models\CosmeticEntitlement;
use App\Models\News;
use App\Models\PathQuest;
use App\Models\Stage;
use App\Models\User;
use App\Opening\OpeningCheck;
use App\Opening\OpeningFinding;
use App\Progression\SnapshotStore;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\ApiTestCase;

class OpeningCheckTest extends ApiTestCase
{
    private function readySite(): void
    {
        $this->artisan('opening:check --seed');
        Stage::query()->update(['number' => 1]);
        $this->serviceToken('progression_editor,user_editor,team_editor,reward_service');
        User::factory()->create(['role' => 'admin']);
        $goals = PathQuest::where('status', PathQuest::STATUS_PUBLISHED)->get()
            ->flatMap(fn (PathQuest $quest) => $quest->forPack()['criteria']['conditions'] ?? [])
            ->where('type', 'team_has')->pluck('milestone')->unique()->values()->all();
        $this->publishGoals($goals);
    }

    /** @param list<string> $keys */
    private function publishGoals(array $keys): void
    {
        app(SnapshotStore::class)->publish([
            'schema_version' => 1,
            'stages' => [['number' => 1, 'threshold' => 0.8, 'module' => []]],
            'milestones' => array_map(fn (string $key) => ['key' => $key, 'graph' => 'test', 'stage' => 1, 'requires' => []], $keys),
        ], null, null);
    }

    /** @return list<string> subjects that would stop a player */
    private function missing(): array
    {
        $errors = array_filter(app(OpeningCheck::class)->run(), fn (OpeningFinding $finding) => $finding->status === OpeningFinding::ERROR);

        return array_values(array_column($errors, 'subject'));
    }

    public function test_a_ready_site_exits_with_zero(): void
    {
        $this->readySite();

        $this->artisan('opening:check')->expectsOutputToContain('Ready.')->assertExitCode(0);
    }

    public function test_a_fresh_site_names_everything_that_stops_a_player_and_exits_with_one(): void
    {
        Stage::query()->delete();

        $this->artisan('opening:check')->assertExitCode(1);
        $this->assertSame(['game server account', 'stage 1', 'goals', 'cosmetics', 'quests', 'achievements', 'admin'], $this->missing());
    }

    public function test_every_problem_says_how_to_fix_it(): void
    {
        foreach (app(OpeningCheck::class)->run() as $finding) {
            $this->assertSame($finding->status === OpeningFinding::OK, $finding->fix === null, $finding->subject);
        }
    }

    public function test_the_seed_mode_loads_what_comes_with_the_site_and_nothing_else(): void
    {
        $this->artisan('opening:check --seed')->assertExitCode(1);

        $this->assertSame(['game server account', 'goals', 'admin'], array_values(array_diff($this->missing(), ['stage 1'])));
        $this->assertSame(0, News::count());
    }

    public function test_seeding_again_keeps_an_edit_made_by_an_admin(): void
    {
        $this->artisan('opening:check --seed');
        Cosmetic::whereKey('arffornia:title/tinkerer')->update(['price' => 7]);

        $this->artisan('opening:check --seed')->expectsOutputToContain('created 0, updated 0, unchanged 37');

        $this->assertSame(7, Cosmetic::find('arffornia:title/tinkerer')->price);
    }

    public function test_the_goals_of_another_pack_are_refused(): void
    {
        $this->readySite();
        $this->publishGoals(['another_pack/first_goal']);

        $this->assertSame(['goals'], $this->missing());
    }

    public function test_the_test_posts_of_the_seeder_are_named(): void
    {
        News::factory()->create(['title' => 'I am short 4']);

        $news = collect(app(OpeningCheck::class)->run())->firstWhere('subject', 'news');

        $this->assertSame(OpeningFinding::WARNING, $news->status);
        $this->assertStringContainsString('1 test posts', $news->message);
    }

    public function test_an_account_without_every_role_does_not_count_as_the_game_server(): void
    {
        $this->readySite();
        DB::table('service_accounts')->update(['roles' => 'progression_editor,user_editor']);

        $this->assertSame(['game server account'], $this->missing());
    }

    public function test_a_missing_table_update_is_the_only_thing_reported(): void
    {
        DB::table('migrations')->where('migration', '2026_12_08_000003_create_cosmetics_tables')->delete();

        $this->assertSame(['tables'], $this->missing());
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function wrongSettings(): array
    {
        return [
            'unknown pack' => [['site.pack' => 'nope']],
            'demo progression' => [['progression.source' => 'fixture']],
        ];
    }

    /** @param array<string, mixed> $settings */
    #[DataProvider('wrongSettings')]
    public function test_a_setting_that_shows_players_the_wrong_thing_is_an_error(array $settings): void
    {
        $this->readySite();
        config($settings);

        $this->assertSame(['settings'], $this->missing());
    }

    public function test_a_player_who_chose_a_path_too_early_gets_the_cosmetic_once_it_is_known(): void
    {
        $player = $this->player();
        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/active", ['path' => 'workshop'])->assertOk();
        $this->assertContains('path cosmetics', $this->missing());

        Artisan::call('opening:check --seed');

        $this->assertSame(['arffornia:title/tinkerer'], CosmeticEntitlement::where('user_id', $player->id)->pluck('cosmetic_key')->all());
        $this->assertNotContains('path cosmetics', $this->missing());
    }

    public function test_a_cosmetic_taken_back_by_staff_is_not_given_again(): void
    {
        $this->artisan('opening:check --seed');
        $player = $this->player();
        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/paths/active", ['path' => 'workshop'])->assertOk();
        app(Wardrobe::class)->revoke($player, 'arffornia:title/tinkerer', 'admin');

        $this->artisan('opening:check --seed');

        $this->assertNotNull(CosmeticEntitlement::where('user_id', $player->id)->value('revoked_at'));
    }
}
