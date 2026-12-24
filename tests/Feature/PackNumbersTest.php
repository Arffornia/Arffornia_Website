<?php

namespace Tests\Feature;

use App\Achievements\BadgeService;
use App\Models\Stage;
use App\Models\User;
use App\Mods\ModCatalog;
use App\Progression\SnapshotStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PackNumbersTest extends TestCase
{
    use RefreshDatabase;

    public static function packs(): array
    {
        return ['small pack' => ['demo-launcher', 39], 'full pack' => ['launcher', 331]];
    }

    #[DataProvider('packs')]
    public function test_home_and_mods_announce_the_mods_of_the_pack_players_get(string $pack, int $count): void
    {
        config(['site.pack' => $pack]);

        $this->withUnencryptedCookie('locale', 'en')->get('/')->assertSee("{$count} mods open up one stage at a time");
        $this->withUnencryptedCookie('locale', 'en')->get('/mods')->assertSee("{$count} mods, one progression");
    }

    #[DataProvider('packs')]
    public function test_every_mod_of_the_pack_is_listed_once(string $pack, int $count): void
    {
        config(['site.pack' => $pack]);
        $catalog = app(ModCatalog::class);

        $this->assertSame($count, count($catalog->mods()) + count($catalog->others()));
    }

    public function test_a_mod_outside_the_small_pack_is_not_shown(): void
    {
        config(['site.pack' => 'demo-launcher']);

        $this->get('/mods')->assertSee('id="mod-create"', false)->assertDontSee('id="mod-oritech"', false);
        $this->get('/')->assertSee('#mod-ae2', false)->assertDontSee('#mod-oritech', false);
    }

    #[DataProvider('stageCounts')]
    public function test_a_badge_for_a_stage_is_shown_only_when_that_stage_exists(int $stageCount, bool $isShown): void
    {
        $this->artisan('achievements:seed-catalogue')->assertSuccessful();
        app(SnapshotStore::class)->publish([
            'schema_version' => 1,
            'stages' => array_map(fn (int $number) => ['number' => $number, 'threshold' => 0.8, 'module' => []], range(1, $stageCount)),
            'milestones' => [['key' => 'a', 'graph' => 'test', 'stage' => 1, 'requires' => []]],
        ], null, null);
        Stage::factory()->create();
        $player = User::factory()->create(['show_badges' => true]);

        $catalogue = array_column(app(BadgeService::class)->catalogue('en')['progression'], 'id');
        $wall = array_column(app(BadgeService::class)->wall($player, null, 'en')['categories']['progression'], 'id');

        $this->assertSame([$isShown, $isShown], [in_array('arffornia:halfway_there', $catalogue, true), in_array('arffornia:halfway_there', $wall, true)]);
        $this->assertContains('arffornia:core_business', $wall);
    }

    public static function stageCounts(): array
    {
        return ['four stages' => [4, false], 'eleven stages' => [11, true]];
    }

    public function test_an_unknown_pack_name_fails_loudly(): void
    {
        config(['site.pack' => 'typo']);

        $this->expectException(\InvalidArgumentException::class);

        app(ModCatalog::class)->packCount();
    }

    public function test_the_showcase_news_carry_no_number_of_mods_stages_or_milestones(): void
    {
        $texts = array_map(file_get_contents(...), glob(resource_path('news/*/*.html')));
        foreach (require resource_path('news/showcase.php') as $post) {
            array_push($texts, $post['title'], $post['title_fr']);
        }

        foreach ($texts as $text) {
            $this->assertDoesNotMatchRegularExpression('/\d+ (mods?\b|stages\b|milestones\b|étapes\b|jalons\b|arbres\b)/u', $text);
        }
    }
}
