<?php

namespace Tests\Feature\Recap;

use App\Contracts\ContractEngine;
use App\Models\Progression;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Progression\ProgressionTestCase;

class RecapTest extends ProgressionTestCase
{
    private Team $team;

    private User $ines;

    private User $tom;

    protected function setUp(): void
    {
        parent::setUp();
        config(['recap.enabled' => true]);
        Carbon::setTestNow('2026-12-10 12:00:00');
        $this->stage(2);
        foreach (['Water power', 'First automation', 'Copper age', 'First electricity'] as $index => $name) {
            $this->milestone(['name' => $name, 'name_fr' => "{$name} FR", 'key' => 'main/'.Str::slug($name, '_'), 'x' => $index]);
        }
        $this->publish()->assertCreated();
        $this->team = $this->team('Les Boulons');
        $this->ines = $this->member($this->team, 'Ines');
        $this->tom = $this->member($this->team, 'Tom');
        Carbon::setTestNow('2026-12-19 12:00:00');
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

    private function completes(User $player, string $key, string $at = '2026-12-15 12:00:00'): void
    {
        DB::table('progression_milestones')->insert([
            'progression_id' => $player->active_progression_id, 'milestone_key' => "main/{$key}", 'completed_at' => $at, 'completed_by' => $player->uuid,
        ]);
    }

    private function opensStage(int $progressionId, int $stage = 2, string $at = '2026-12-15 12:00:00'): void
    {
        DB::table('progression_events')->insert(['progression_id' => $progressionId, 'type' => 'stage_opened', 'stage_number' => $stage, 'occurred_at' => $at]);
    }

    private function recap(?User $player = null, string $since = '2026-12-10 12:00:00', string $locale = 'en'): TestResponse
    {
        $player ??= $this->ines;

        return $this->asService('reward_service')->getJson("/api/players/{$player->uuid}/recap?locale={$locale}&since=".Carbon::parse($since)->getTimestampMs())->assertOk();
    }

    /** @return array<string, string> type => text */
    private function texts(TestResponse $response): array
    {
        return array_column($response->json('facts'), 'text', 'type');
    }

    private function everythingHappens(): void
    {
        config(['contracts.enabled' => true]);
        app(ContractEngine::class)->openNow('crew_bread', 5);
        $this->completes($this->tom, 'water_power');
        $this->completes($this->tom, 'first_automation', '2026-12-16 12:00:00');
        $this->opensStage($this->team->progression_id);
        $other = $this->team('Les Écrous');
        $this->member($other, 'Lea');
        $this->opensStage($other->progression_id);
    }

    public function test_a_long_absence_reads_as_five_facts_in_a_fixed_order(): void
    {
        $this->everythingHappens();

        $this->assertSame([
            'team_milestones' => 'Your team completed “First automation” and “Water power”. Thanks to Tom.',
            'team_stage' => 'Your team reached stage 2.',
            'other_stages' => 'Team “Les Écrous” reached stage 2.',
            'contract' => 'Contract of the week “Bread for the orbital crew”: the server has delivered 0 of 25 shares. Deliver one and the whole reward is yours.',
            'next_step' => 'Next for your team: “Copper age”.',
        ], $this->texts($this->recap()));
    }

    public function test_the_data_carries_what_the_game_shows_with_each_fact(): void
    {
        $this->everythingHappens();

        $data = array_column($this->recap()->json('facts'), 'data', 'type');

        $this->assertSame(['milestones' => ['main/first_automation', 'main/water_power'], 'players' => ['Tom']], $data['team_milestones']);
        $this->assertSame(['stage' => 2], $data['team_stage']);
        $this->assertSame(['teams' => [['name' => 'Les Écrous', 'stage' => 2]]], $data['other_stages']);
        $this->assertSame(['open', 0], [$data['contract']['status'], $data['contract']['player_crates']]);
        $this->assertSame(['milestone' => 'main/copper_age'], $data['next_step']);
    }

    public function test_a_target_that_cannot_be_done_now_gives_way_to_one_that_can(): void
    {
        $locked = $this->milestone(['name' => 'Far away', 'key' => 'main/far_away', 'x' => 9, 'stage_id' => $this->stage(3)->id]);
        $this->publish()->assertCreated();
        Progression::whereKey($this->team->progression_id)->update(['current_milestone_id' => $locked->id]);

        $this->assertSame('Next for your team: “Water power”.', $this->texts($this->recap())['next_step']);
    }

    public function test_a_team_named_after_a_hidden_founder_who_left_loses_its_name(): void
    {
        $team = $this->team("Zoe's party");
        $this->member($team, 'Max');
        $zoe = $this->player(['name' => 'Zoe', 'show_in_rankings' => false]);
        $team->forceFill(['founder_id' => $zoe->id])->save();
        $this->opensStage($team->progression_id);

        $this->assertSame('A team reached stage 2.', $this->texts($this->recap())['other_stages']);
    }

    public function test_a_team_still_named_after_the_old_name_of_a_hidden_founder_loses_its_name(): void
    {
        $team = $this->team("OldZoe's Party");
        $zoe = $this->member($team, 'Zoe', ['show_in_rankings' => false]);
        $this->member($team, 'Max');
        $team->forceFill(['founder_id' => $zoe->id])->save();
        $this->opensStage($team->progression_id);

        $this->assertSame('A team reached stage 2.', $this->texts($this->recap())['other_stages']);
    }

    public function test_a_team_name_is_one_short_line_without_colours(): void
    {
        $team = $this->team("§cLes\n[Staff] Écrous".str_repeat('!', 60));
        $this->member($team, 'Max');
        $this->opensStage($team->progression_id);

        $this->assertSame('Team “Les [Staff] Écrous'.str_repeat('!', 22).'...” reached stage 2.', $this->texts($this->recap())['other_stages']);
    }

    public function test_solo_players_at_the_same_stage_are_one_line(): void
    {
        foreach (['Zoe', 'Max'] as $name) {
            $this->opensStage($this->player(['name' => $name])->active_progression_id);
        }

        $this->assertSame('A solo player reached stage 2.', $this->texts($this->recap())['other_stages']);
    }

    public function test_an_unknown_player_and_a_wrong_date_are_refused(): void
    {
        $this->asService('reward_service')->getJson('/api/players/'.str_repeat('f', 32).'/recap')->assertNotFound();
        $this->asService('reward_service')->getJson("/api/players/{$this->ines->uuid}/recap?since=12")->assertUnprocessable();
    }

    public function test_a_very_long_absence_tells_the_last_sixty_days(): void
    {
        $this->recap(since: '2026-01-01 00:00:00')->assertJsonPath('since', '2026-10-20T12:00:00Z');
    }

    public function test_the_recap_speaks_french(): void
    {
        $this->everythingHappens();

        $this->assertSame([
            'team_milestones' => 'Ton équipe a terminé « First automation FR » et « Water power FR ». Merci à Tom.',
            'team_stage' => 'Ton équipe a atteint l’étape 2.',
            'other_stages' => 'L’équipe « Les Écrous » a atteint l’étape 2.',
            'contract' => 'Contrat de la semaine « Du pain pour l’équipage » : le serveur a livré 0 parts sur 25. Livres-en une et toute la récompense est à toi.',
            'next_step' => 'Prochain objectif de ton équipe : « Copper age FR ».',
        ], $this->texts($this->recap(locale: 'fr')));
    }

    #[DataProvider('absences')]
    public function test_the_recap_needs_twelve_hours_of_absence(string $since, bool $shown): void
    {
        $response = $this->recap(since: $since)->assertJsonPath('shown', $shown);

        $this->assertSame($shown, $response->json('facts') !== []);
    }

    /** @return array<string, array{string, bool}> */
    public static function absences(): array
    {
        return ['11 hours' => ['2026-12-19 01:00:00', false], '12 hours' => ['2026-12-19 00:00:00', true], '13 hours' => ['2026-12-18 23:00:00', true], 'the future' => ['2027-01-01 00:00:00', false]];
    }

    public function test_when_nothing_happened_only_the_next_step_is_left(): void
    {
        $this->completes($this->tom, 'water_power', '2026-12-09 12:00:00');
        $this->completes($this->ines, 'first_automation');

        $this->assertSame(['next_step'], array_keys($this->texts($this->recap())));
    }

    public function test_many_milestones_stay_one_fact(): void
    {
        foreach (['water_power', 'first_automation', 'copper_age'] as $day => $key) {
            $this->completes($this->tom, $key, '2026-12-1'.($day + 2).' 12:00:00');
        }

        $this->assertSame('Your team completed “Copper age”, “First automation” and 1 more goal. Thanks to Tom.', $this->texts($this->recap())['team_milestones']);
    }

    public function test_a_teammate_who_hides_their_presence_is_not_named(): void
    {
        $this->tom->forceFill(['show_online' => false])->save();
        $this->completes($this->tom, 'water_power');

        $response = $this->recap();

        $this->assertSame('Your team completed “Water power”.', $this->texts($response)['team_milestones']);
        $this->assertStringNotContainsString('Tom', $response->getContent());
    }

    public function test_a_former_teammate_is_not_named(): void
    {
        $this->completes($this->tom, 'water_power');
        $this->tom->forceFill(['team_id' => null])->save();

        $this->assertStringNotContainsString('Tom', $this->recap()->getContent());
    }

    public function test_a_player_who_changed_team_reads_the_new_team_only(): void
    {
        $this->completes($this->tom, 'water_power');
        $new = $this->team('Les Écrous');
        $this->completes($this->member($new, 'Lea'), 'copper_age');
        $this->ines->forceFill(['team_id' => $new->id, 'active_progression_id' => $new->progression_id])->save();

        $this->assertSame('Your team completed “Copper age”. Thanks to Lea.', $this->texts($this->recap($this->ines->fresh()))['team_milestones']);
    }

    /** @param callable(self): int $arrange returns the progression that opened a stage */
    #[DataProvider('others')]
    public function test_other_players_appear_only_as_their_settings_allow(callable $arrange, ?string $text): void
    {
        $this->opensStage($arrange($this));

        $response = $this->recap();

        $this->assertSame($text, $this->texts($response)['other_stages'] ?? null);
        $this->assertStringNotContainsString('Zoe', $response->getContent());
    }

    /** @return array<string, array{callable, string|null}> */
    public static function others(): array
    {
        $team = function (string $name, bool $isPublic, array ...$members) {
            return function (self $test) use ($name, $isPublic, $members) {
                $team = $test->team($name, $isPublic);
                foreach ($members as $index => $attributes) {
                    $test->member($team, ['Zoe', 'Max'][$index], $attributes);
                }

                return $team->progression_id;
            };
        };
        $solo = fn (array $attributes) => function (self $test) use ($attributes) {
            $player = $test->player(['name' => 'Zoe']);
            $player->forceFill($attributes)->save();

            return $player->active_progression_id;
        };

        return [
            'a team, never its players' => [$team('Les Écrous', true, [], []), 'Team “Les Écrous” reached stage 2.'],
            'a private progression is left out' => [$team('Les Écrous', false, []), null],
            'a team whose members all left the rankings is left out' => [$team('Les Écrous', true, ['show_in_rankings' => false]), null],
            'one member out of two left the rankings' => [$team('Les Écrous', true, ['show_in_rankings' => false], []), 'Team “Les Écrous” reached stage 2.'],
            'a team named after a member who left the rankings' => [$team("Zoe's party", true, ['show_in_rankings' => false], []), 'A team reached stage 2.'],
            'a player alone is not named' => [$solo([]), 'A solo player reached stage 2.'],
            'a player alone who left the rankings is left out' => [$solo(['show_in_rankings' => false]), null],
        ];
    }

    public function test_only_three_teams_are_named_and_the_rest_counted(): void
    {
        foreach (['A', 'B', 'C', 'D', 'E'] as $index => $name) {
            $team = $this->team("Team {$name}");
            $this->member($team, "Member {$name}");
            $this->opensStage($team->progression_id, at: "2026-12-1{$index} 13:00:00");
        }

        $this->assertSame('Team “Team E” reached stage 2, team “Team D” reached stage 2, team “Team C” reached stage 2. 2 other groups moved on too.', $this->texts($this->recap())['other_stages']);
    }

    public function test_a_progression_a_team_replaced_is_not_told_twice(): void
    {
        $team = $this->team('Les Écrous');
        $lea = $this->member($team, 'Lea');
        $unused = Progression::create(['max_stage_id' => $this->stage->id, 'completed_milestones' => []]);
        $this->member($this->team('Les Rivets'), 'Max', ['team_id' => null, 'active_progression_id' => $unused->id]);
        $this->opensStage($team->progression_id);
        $this->opensStage($unused->id);
        $unused->forceFill(['merged_into_id' => $lea->active_progression_id])->save();

        $this->assertSame('Team “Les Écrous” reached stage 2.', $this->texts($this->recap())['other_stages']);
    }

    public function test_a_disbanded_team_is_left_out(): void
    {
        $team = $this->team('Gone');
        $this->member($team, 'Lea');
        $this->opensStage($team->progression_id);
        $team->delete();

        $this->assertArrayNotHasKey('other_stages', $this->texts($this->recap()));
    }

    public function test_the_contract_line_follows_the_players_own_part(): void
    {
        config(['contracts.enabled' => true]);
        $contract = app(ContractEngine::class)->openNow('crew_bread', 3);
        DB::table('orbital_contract_players')->insert(['contract_id' => $contract->id, 'user_id' => $this->ines->id, 'crates' => 2]);
        $this->assertStringContainsString('Yours is in', $this->texts($this->recap())['contract']);

        $contract->update(['status' => 'completed', 'completed_at' => '2026-12-18 19:00:00']);
        $this->assertStringContainsString('you were part of it', $this->texts($this->recap())['contract']);
        $this->assertStringContainsString('still earns the reward', $this->texts($this->recap($this->tom))['contract']);

        $contract->update(['completed_at' => '2026-12-09 19:00:00']);
        $this->assertArrayNotHasKey('contract', $this->texts($this->recap()));
    }

    public function test_the_contract_is_not_mentioned_while_it_is_off(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3);

        $this->assertArrayNotHasKey('contract', $this->texts($this->recap()));
    }

    public function test_without_a_date_the_last_seen_time_is_used_and_a_first_visit_has_no_recap(): void
    {
        $this->asService('reward_service')->getJson("/api/players/{$this->ines->uuid}/recap")->assertOk()->assertJsonPath('shown', false);

        $this->ines->forceFill(['last_connexion' => '2026-12-12 12:00:00'])->save();
        $this->asService('reward_service')->getJson("/api/players/{$this->ines->uuid}/recap")->assertOk()
            ->assertJsonPath('shown', true)->assertJsonPath('since', '2026-12-12T12:00:00Z');
    }

    public function test_only_the_owner_an_admin_and_the_game_server_read_it(): void
    {
        $url = "/api/players/{$this->ines->uuid}/recap";

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->getJson($url)->assertUnauthorized();
        $this->actingAs($this->tom)->getJson($url)->assertForbidden();
        $this->actingAs($this->ines)->getJson($url)->assertOk();
        $this->actingAs($this->admin())->getJson($url)->assertOk();
        $this->asService('nuvotifier_service')->getJson($url)->assertForbidden();
    }

    public function test_the_route_does_not_exist_while_the_feature_is_off(): void
    {
        config(['recap.enabled' => false]);

        $this->asService('reward_service')->getJson("/api/players/{$this->ines->uuid}/recap")->assertNotFound()->assertJsonPath('code', 'feature_off');
        $this->assertFalse((require config_path('recap.php'))['enabled']);
    }
}
