<?php

namespace Tests\Feature\Recap;

use App\Models\OrbitalContract;
use App\Models\Progression;
use App\Models\Team;
use App\Models\User;
use App\Recap\Evening;
use App\Recap\EveningJournal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Progression\ProgressionTestCase;

class EveningJournalTest extends ProgressionTestCase
{
    private Team $team;

    private User $ines;

    private User $tom;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 12:00:00');
        $this->stage(2);
        foreach (['Water power', 'First automation', 'Copper age', 'First electricity', 'Steel'] as $index => $name) {
            $this->milestone(['name' => $name, 'name_fr' => "{$name} FR", 'key' => 'main/'.Str::slug($name, '_'), 'x' => $index]);
        }
        $this->publish()->assertCreated();
        $this->artisan('achievements:seed-catalogue')->assertSuccessful();
        $this->team = $this->team('Les Boulons');
        $this->ines = $this->member($this->team, 'Ines');
        $this->tom = $this->member($this->team, 'Tom');
        Carbon::setTestNow('2026-12-20 11:00:00');
    }

    private function team(string $name, bool $isPublic = true): Team
    {
        $progression = Progression::create(['max_stage_id' => $this->stage->id, 'completed_milestones' => [], 'is_public' => $isPublic]);

        return Team::create(['id' => (string) Str::uuid(), 'name' => $name, 'progression_id' => $progression->id]);
    }

    private function member(Team $team, string $name, array $attributes = []): User
    {
        $user = $this->player(['name' => $name]);
        $user->forceFill(['team_id' => $team->id, 'active_progression_id' => $team->progression_id, ...$attributes])->save();

        return $user;
    }

    /** Times are UTC: 20:00 is 21:00 in Paris. */
    private function delivers(User $player, string $key, string $at = '2026-12-19 20:00:00'): void
    {
        DB::table('progression_milestones')->insert([
            'progression_id' => $player->active_progression_id, 'milestone_key' => "main/{$key}", 'completed_at' => $at, 'completed_by' => $player->uuid,
        ]);
    }

    private function opensStage(int $progressionId, int $stage = 2, string $at = '2026-12-19 21:00:00'): void
    {
        DB::table('progression_events')->insert(['progression_id' => $progressionId, 'type' => 'stage_opened', 'stage_number' => $stage, 'occurred_at' => $at]);
    }

    private function wins(User $player, string $badge, string $at = '2026-12-19 20:30:00'): void
    {
        DB::table('user_achievements')->insert(['user_id' => $player->id, 'achievement_id' => "arffornia:{$badge}", 'level' => 1, 'unlocked_at' => $at, 'source' => 'game']);
    }

    private function leavesATrace(string $name, string $at = '2026-12-19 20:00:00'): void
    {
        $player = User::where('name', $name)->sole();
        DB::table('progression_events')->insert(['progression_id' => $player->active_progression_id, 'type' => 'module_delivered', 'actor' => $player->uuid, 'occurred_at' => $at]);
    }

    /** @return list<string> */
    private function journal(string $locale = 'en'): array
    {
        return explode("\n", app(EveningJournal::class)->text(Evening::of('2026-12-19 20:00', '2026-12-20 01:00'), $locale));
    }

    private function everythingHappens(): void
    {
        config(['contracts.enabled' => false]);
        $this->delivers($this->ines, 'water_power');
        $this->delivers($this->tom, 'first_automation', '2026-12-19 20:10:00');
        $this->opensStage($this->team->progression_id);
        $this->wins($this->tom, 'hot_feet');
        $this->wins($this->ines, 'took_stairs');
        $this->delivers($this->player(['name' => 'Lea', 'show_in_rankings' => false]), 'steel');
        $this->leavesATrace('Lea');
    }

    public function test_an_evening_reads_as_a_title_and_five_sentences(): void
    {
        $this->everythingHappens();

        $this->assertSame([
            'Journal of Saturday 19 December',
            '2 rockets launched, one for each goal delivered: “First automation” and “Water power”. Thanks to Ines and Tom.',
            'Stage 2 opened by Les Boulons, a first on the server.',
            'Badge won for the first time on the server: “Hot Feet” (Enter the Nether) by Tom.',
            'Small accident: someone took a long fall. We will not say who.',
            'For next time: “Copper age”.',
        ], $this->journal());
    }

    public function test_the_command_writes_it_in_french_by_default(): void
    {
        $this->everythingHappens();

        $this->assertSame(0, Artisan::call('evening:journal', ['--from' => '2026-12-19 20:00', '--to' => '2026-12-20 01:00']));

        $this->assertSame(implode("\n", [
            'Journal du samedi 19 décembre',
            '2 fusées parties, une par objectif livré : « First automation FR » et « Water power FR ». Merci à Ines et Tom.',
            'Étape 2 ouverte par Les Boulons, une première sur le serveur.',
            'Badge gagné pour la première fois sur le serveur : « Les pieds au chaud » (Entre dans le Nether) par Tom.',
            'Petit accident : quelqu’un est tombé de haut. On ne dira pas qui.',
            'Pour la prochaine fois : « Copper age FR ».',
        ]), trim(Artisan::output()));
        $this->assertSame('en', app()->getLocale());
    }

    public function test_a_quiet_evening_says_so_and_still_gives_one_thing_to_do(): void
    {
        $this->delivers($this->tom, 'water_power', '2026-12-18 20:00:00');

        $this->assertSame(['Journal of Saturday 19 December', 'A quiet evening, nothing to tell this time.', 'For next time: “First automation”.'], $this->journal());
    }

    public function test_an_empty_server_gets_an_answer_too(): void
    {
        $this->assertSame(['Journal of Saturday 19 December', 'A quiet evening, nothing to tell this time.'], $this->journal());
    }

    public function test_only_what_happened_between_the_two_hours_is_told(): void
    {
        $this->delivers($this->tom, 'water_power', '2026-12-19 18:59:59');
        $this->delivers($this->tom, 'first_automation', '2026-12-19 19:00:00');
        $this->delivers($this->tom, 'copper_age', '2026-12-20 00:00:00');

        $this->assertSame('1 rocket launched, one goal delivered: “First automation”. Thanks to Tom.', $this->journal()[1]);
    }

    /** @param array<string, bool> $settings */
    #[DataProvider('optOuts')]
    public function test_a_player_who_opted_out_is_never_named(array $settings): void
    {
        $this->everythingHappens();
        $this->tom->forceFill($settings)->save();

        $this->assertStringNotContainsString('Tom', implode("\n", $this->journal()));
    }

    /** @return array<string, array{array<string, bool>}> */
    public static function optOuts(): array
    {
        return ['rankings' => [['show_in_rankings' => false]], 'online' => [['show_online' => false]]];
    }

    public function test_hidden_badges_are_not_told(): void
    {
        $this->everythingHappens();
        User::query()->update(['show_badges' => false]);

        $this->assertStringNotContainsString('Hot Feet', implode("\n", $this->journal()));
        $this->assertStringNotContainsString('accident', implode("\n", $this->journal()));
    }

    public function test_a_private_progression_leaves_no_trace(): void
    {
        $private = $this->team('Les Ombres', false);
        $zoe = $this->member($private, 'Zoe');
        $this->delivers($zoe, 'water_power');
        $this->opensStage($private->progression_id);

        $this->assertSame(['Journal of Saturday 19 December', 'A quiet evening, nothing to tell this time.'], $this->journal());
    }

    public function test_a_goal_copied_by_a_team_change_counts_once_and_hides_with_its_private_copy(): void
    {
        $this->delivers($this->tom, 'water_power');
        $solo = $this->player(['name' => 'Zoe']);
        DB::table('progression_milestones')->insert(['progression_id' => $solo->active_progression_id, 'milestone_key' => 'main/water_power', 'completed_at' => '2026-12-19 20:00:00']);
        $this->assertStringStartsWith('1 rocket launched', $this->journal()[1]);

        Progression::whereKey($solo->active_progression_id)->update(['is_public' => false]);
        $this->assertSame('A quiet evening, nothing to tell this time.', $this->journal()[1]);
    }

    public function test_an_accident_is_told_only_when_three_players_were_there_that_evening(): void
    {
        $this->member($this->team, 'Lea');
        $this->wins($this->ines, 'took_stairs');
        $this->leavesATrace('Tom');
        $this->leavesATrace('Lea', '2026-12-20 14:00:00');
        $this->assertStringNotContainsString('accident', implode("\n", $this->journal()));

        $this->leavesATrace('Lea');
        $this->assertStringContainsString('accident', implode("\n", $this->journal()));
    }

    public function test_a_team_named_after_a_player_who_hides_their_presence_loses_its_name(): void
    {
        $this->team->update(['name' => "Tom's Party"]);
        $this->tom->forceFill(['show_online' => false])->save();
        $this->opensStage($this->team->progression_id);

        $this->assertSame('Stage 2 opened by a team, a first on the server.', $this->journal()[1]);
    }

    public function test_a_first_badge_won_in_the_same_second_names_nobody(): void
    {
        $this->wins($this->tom, 'hot_feet');
        $this->wins($this->ines, 'hot_feet');

        $this->assertSame('Badge won for the first time on the server: “Hot Feet” (Enter the Nether).', $this->journal()[1]);
    }

    public function test_hours_over_two_days_are_never_a_record(): void
    {
        foreach (['water_power' => '2026-12-17 20:00:00', 'first_automation' => '2026-12-19 20:00:00', 'copper_age' => '2026-12-19 21:00:00', 'steel' => '2026-12-20 12:00:00'] as $key => $at) {
            $this->delivers($this->tom, $key, $at);
        }

        $text = app(EveningJournal::class)->text(Evening::of('2026-12-19 18:00', '2026-12-20 18:00'), 'en');

        $this->assertStringContainsString('3 rockets', $text);
        $this->assertStringNotContainsString('record', $text);
    }

    public function test_a_first_time_is_not_claimed_when_a_hidden_player_was_first(): void
    {
        $zoe = $this->member($this->team('Les Ombres', false), 'Zoe', ['show_badges' => false]);
        $this->wins($zoe, 'hot_feet', '2026-12-19 20:29:00');
        $this->opensStage($zoe->active_progression_id, at: '2026-12-19 20:59:00');
        $this->wins($this->tom, 'hot_feet');
        $this->opensStage($this->team->progression_id);

        $this->assertSame(['Journal of Saturday 19 December', 'Stage 2 opened by Les Boulons.'], $this->journal());
    }

    #[DataProvider('earlierDays')]
    public function test_a_record_beats_every_day_before(array $before, bool $isRecord): void
    {
        foreach (['water_power', 'first_automation', 'copper_age'] as $key) {
            $this->delivers($this->tom, $key);
        }
        $other = $this->member($this->team('Les Ombres', false), 'Zoe');
        foreach ($before as $key => $at) {
            $this->delivers($other, $key, $at);
        }

        $this->assertSame($isRecord, str_contains($this->journal()[1], 'That is a record'));
    }

    /** @return array<string, array{array<string, string>, bool}> */
    public static function earlierDays(): array
    {
        return [
            'no day before' => [[], false],
            'two the day before' => [['water_power' => '2026-12-18 20:00:00', 'steel' => '2026-12-18 21:00:00'], true],
            'three over midnight, in a hidden team' => [['water_power' => '2026-12-17 21:00:00', 'steel' => '2026-12-17 22:30:00', 'copper_age' => '2026-12-18 01:00:00'], false],
            'three goals no longer in the tree' => [['gone_1' => '2026-12-18 20:00:00', 'gone_2' => '2026-12-18 21:00:00', 'gone_3' => '2026-12-18 21:30:00'], false],
            'three over two evenings' => [['water_power' => '2026-12-17 21:00:00', 'steel' => '2026-12-17 22:30:00', 'copper_age' => '2026-12-18 20:00:00'], true],
        ];
    }

    public function test_the_contract_is_told_when_the_feature_is_on(): void
    {
        OrbitalContract::create([
            'key' => 'crew_bread', 'status' => 'completed', 'criteria' => [], 'target' => 16, 'icon' => 'minecraft:bread', 'task' => ['en' => '', 'fr' => ''],
            'name' => ['en' => 'Bread', 'fr' => 'Du pain'], 'brief' => ['en' => '', 'fr' => ''], 'reward' => [], 'path_xp' => 0,
            'active_players' => 3, 'goal' => 15, 'opened_at' => '2026-12-14 17:00:00', 'completed_at' => '2026-12-19 19:00:00',
        ]);
        config(['contracts.enabled' => false]);
        $this->assertSame('A quiet evening, nothing to tell this time.', $this->journal()[1]);

        config(['contracts.enabled' => true]);
        $this->assertSame('Contrat de la semaine rempli ensemble : « Du pain ».', $this->journal('fr')[1]);
    }

    public function test_a_team_name_cannot_call_everyone_in_the_chat(): void
    {
        $this->team->update(['name' => "@everyone\nfree"]);
        $this->opensStage($this->team->progression_id);

        $this->assertSame("Stage 2 opened by @\u{200B}everyone free, a first on the server.", $this->journal()[1]);
    }

    /** @param array<string, string> $options */
    #[DataProvider('badOptions')]
    public function test_the_command_refuses_hours_it_cannot_read(array $options): void
    {
        $this->artisan('evening:journal', $options)->assertFailed();
    }

    /** @return array<string, array{array<string, string>}> */
    public static function badOptions(): array
    {
        return [
            'not a date' => [['--from' => 'yesterday']],
            'a day that does not exist' => [['--from' => '2026-02-30 20:00']],
            'the end first' => [['--from' => '2026-12-19 20:00', '--to' => '2026-12-19 19:00']],
            'more than a day' => [['--from' => '2026-12-19 20:00', '--to' => '2026-12-20 20:01']],
            'another language' => [['--locale' => 'de']],
        ];
    }

    public function test_without_hours_it_is_last_evening(): void
    {
        $evening = Evening::of(null, null);

        $this->assertSame(['2026-12-19 17:00', '2026-12-20 03:00'], [$evening->from->format('Y-m-d H:i'), $evening->to->format('Y-m-d H:i')]);
    }

    public function test_the_admin_page_shows_both_languages_and_explains_a_mistake(): void
    {
        $this->everythingHappens();
        $page = '/admin/journal?from=2026-12-19T20:00&to=2026-12-20T01:00';

        $this->actingAs($this->admin(), 'web')->withUnencryptedCookie('locale', 'fr')->get($page)->assertOk()
            ->assertSee('Journal du samedi 19 décembre')->assertSee('Journal of Saturday 19 December')->assertSee('data-journal-copy="fr"', false);
        $this->get('/admin/journal?from=2026-12-19T20:00&to=2026-12-19T19:00')->assertOk()->assertSee('La fin doit venir après le début')->assertDontSee('data-journal-copy', false);
        $this->get('/admin/journal?from=2026-12-19T20:00:00&to[]=1')->assertOk()->assertSee('Écris la date et l’heure ainsi');
    }

    public function test_players_cannot_open_the_admin_page(): void
    {
        $this->actingAs($this->tom, 'web')->get('/admin/journal')->assertForbidden();
    }
}
