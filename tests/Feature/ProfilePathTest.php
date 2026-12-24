<?php

namespace Tests\Feature;

use App\Models\Progression;
use App\Models\User;
use App\Paths\PathProgress;
use App\Progression\SnapshotStore;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\ApiTestCase;

class ProfilePathTest extends ApiTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        $this->artisan('paths:seed-quests')->assertSuccessful();
        app(SnapshotStore::class)->publish([
            'schema_version' => 1,
            'stages' => array_map(fn (int $number) => ['number' => $number, 'threshold' => 1.0, 'module' => []], [1, 2, 3]),
            'milestones' => [
                ['key' => 'tutorial/water_power', 'graph' => 'tutorial', 'stage' => 1, 'requires' => []],
                ['key' => 'tutorial/first_storage', 'graph' => 'tutorial', 'stage' => 1, 'requires' => []],
            ],
        ], null, null);
        $this->player = $this->player(['name' => 'Gold']);
        $this->withUnencryptedCookie('locale', 'en');
    }

    private function choose(string $path): void
    {
        app(PathProgress::class)->choose($this->player, $path);
    }

    /** @return list<string> */
    private function openQuests(): array
    {
        preg_match_all('/data-quest="([^"]+)"/', (string) $this->actingAs($this->player)->get('/profile')->assertOk()->getContent(), $found);

        return $found[1];
    }

    public function test_the_profile_shows_the_path_its_level_and_points(): void
    {
        $this->choose('workshop');
        app(PathProgress::class)->completeQuest($this->player, 'arffornia:workshop/small_gears');

        $this->get('/profile/Gold')->assertSeeInOrder(['Workshop path', 'Level 1 of 5', 'Tinkerer', '50 / 200 points']);
    }

    public function test_the_easiest_quests_come_first_and_a_finished_one_leaves_the_list(): void
    {
        $this->choose('workshop');
        $before = $this->openQuests();

        app(PathProgress::class)->completeQuest($this->player, 'arffornia:workshop/small_gears');

        $this->assertCount(3, $before);
        $this->assertContains('arffornia:workshop/small_gears', $before);
        $this->assertNotContains('arffornia:workshop/small_gears', $this->openQuests());
    }

    public function test_a_quest_that_waits_for_a_milestone_is_not_listed_before_it(): void
    {
        $this->choose('workshop');
        $quest = DB::table('path_quests')->where('path', 'workshop')->where('document', 'like', '%water_power%')->value('key');
        DB::table('path_quests')->where('key', '!=', $quest)->update(['status' => 'retired']);
        $this->assertSame([], $this->openQuests());

        DB::table('progression_milestones')->insert(['progression_id' => $this->player->active_progression_id, 'milestone_key' => 'tutorial/water_power', 'completed_at' => now()]);

        $this->assertSame([$quest], $this->openQuests());
    }

    public function test_a_quest_is_listed_once_the_goal_of_the_configured_pack_is_done(): void
    {
        config(['site.pack' => 'demo-launcher']);
        $this->choose('workshop');
        $key = 'arffornia:workshop/small_network';
        $row = DB::table('path_quests')->where('key', $key);
        $document = json_decode((string) $row->value('document'), true);
        unset($document['criteria']['conditions']);
        $row->update(['document' => json_encode($document)]);
        DB::table('path_quests')->where('key', '!=', $key)->update(['status' => 'retired']);
        $this->assertSame([], $this->openQuests());

        DB::table('progression_milestones')->insert(['progression_id' => $this->player->active_progression_id, 'milestone_key' => 'tutorial/first_storage', 'completed_at' => now()]);

        $this->assertSame([$key], $this->openQuests());
    }

    public static function packs(): array
    {
        return ['small pack' => ['demo-launcher', []], 'full pack' => ['launcher', ['arffornia:frontier/naga']]];
    }

    /** @param list<string> $expected */
    #[DataProvider('packs')]
    public function test_a_quest_about_a_mod_is_listed_only_when_the_pack_has_it(string $pack, array $expected): void
    {
        config(['site.pack' => $pack]);
        $this->choose('frontier');
        $naga = DB::table('path_quests')->where('key', 'arffornia:frontier/naga');
        $document = json_decode((string) $naga->value('document'), true);
        unset($document['criteria']['conditions']);
        $naga->update(['status' => 'published', 'document' => json_encode($document)]);
        DB::table('path_quests')->where('key', '!=', 'arffornia:frontier/naga')->update(['status' => 'retired']);

        $this->assertSame($expected, $this->openQuests());
    }

    public function test_a_player_without_a_path_reads_where_to_pick_one(): void
    {
        $this->actingAs($this->player)->get('/profile')->assertSee('No path yet. In game, press Esc');
        $this->actingAs($this->player([]))->get('/profile/Gold')->assertSee('No path picked yet')->assertDontSee('No path yet. In game');
    }

    public function test_the_path_is_hidden_from_others_when_the_player_left_the_rankings(): void
    {
        $this->choose('workshop');
        $this->player->forceFill(['show_in_rankings' => false])->save();

        $this->get('/profile/Gold')->assertDontSee('data-profile-path', false);
        $this->actingAs($this->player([]))->get('/profile/Gold')->assertDontSee('data-profile-path', false);
        $this->actingAs($this->player)->get('/profile/Gold')->assertSee('Workshop path');
        $this->actingAs($this->player(['role' => 'user,admin']))->get('/profile/Gold')->assertSee('Workshop path');
    }

    public function test_the_quests_of_a_private_progression_are_hidden_from_others(): void
    {
        $this->choose('workshop');
        Progression::findOrFail($this->player->active_progression_id)->forceFill(['is_public' => false])->save();

        $this->actingAs($this->player([]))->get('/profile/Gold')->assertSee('Workshop path')->assertDontSee('data-quest', false);
    }

    public function test_the_owner_of_a_private_progression_still_reads_their_quests(): void
    {
        $this->choose('workshop');
        Progression::findOrFail($this->player->active_progression_id)->forceFill(['is_public' => false])->save();

        $this->assertCount(3, $this->openQuests());
    }

    public function test_the_card_speaks_french(): void
    {
        $this->choose('workshop');

        $this->withUnencryptedCookie('locale', 'fr')->get('/profile/Gold')->assertSeeInOrder(['Voie de l’Atelier', 'Niveau 1 sur 5', 'Bricoleur', '0 / 200 points', 'Quêtes à faire']);
    }
}
