<?php

namespace Tests\Feature\I18n;

use App\Models\Milestone;
use App\Models\News;
use App\Models\PendingReward;
use App\Models\ProgressionGraph;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Arffornia_Website#100: database text in the visitor's locale, English as the fallback. */
class DatabaseContentLocaleTest extends TestCase
{
    use RefreshDatabase;

    private Stage $stage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stage = Stage::factory()->create(['name' => 'The beginning', 'name_fr' => 'Le début']);
    }

    private function bilingualNews(): News
    {
        return News::factory()->create([
            'title' => 'Server opening', 'title_fr' => 'Ouverture du serveur',
            'content' => '<p>Come and play</p>', 'content_fr' => '<p>Venez jouer</p>',
        ]);
    }

    private function bilingualItem(array $attributes = []): ShopItem
    {
        return ShopItem::factory()->create(array_merge([
            'name' => 'Diamond pack', 'name_fr' => 'Pack de diamants',
            'description' => 'Some diamonds', 'description_fr' => 'Quelques diamants',
        ], $attributes));
    }

    /** @return array<string, array{string, string, string}> */
    public static function locales(): array
    {
        return [
            'en' => ['en', 'Server opening', 'Ouverture du serveur'],
            'fr' => ['fr', 'Ouverture du serveur', 'Server opening'],
        ];
    }

    #[DataProvider('locales')]
    public function test_news_pages_show_the_visitors_locale(string $locale, string $expected, string $other): void
    {
        $news = $this->bilingualNews();

        foreach (['/', '/news', "/news/{$news->id}"] as $page) {
            $this->withUnencryptedCookie('locale', $locale)->get($page)
                ->assertOk()
                ->assertSee($expected)
                ->assertDontSee($other);
        }
    }

    public function test_news_page_shows_the_french_content_in_french(): void
    {
        $news = $this->bilingualNews();

        $this->withUnencryptedCookie('locale', 'fr')->get("/news/{$news->id}")
            ->assertSee('Venez jouer', false)
            ->assertDontSee('Come and play', false);
    }

    public function test_news_without_french_falls_back_to_english_in_french(): void
    {
        $news = News::factory()->create(['title' => 'English only', 'content' => '<p>English body</p>']);

        $this->withUnencryptedCookie('locale', 'fr')->get("/news/{$news->id}")
            ->assertOk()
            ->assertSee('English only')
            ->assertSee('English body', false);
    }

    public function test_news_written_only_in_french_shows_french_in_english(): void
    {
        $news = News::factory()->create(['title' => '', 'title_fr' => 'Seulement en français', 'content' => '', 'content_fr' => '<p>Corps</p>']);

        $this->withUnencryptedCookie('locale', 'en')->get("/news/{$news->id}")
            ->assertOk()
            ->assertSee('Seulement en français')
            ->assertSee('Corps', false);
    }

    /** @return array<string, array{string}> */
    public static function localeCodes(): array
    {
        return ['en' => ['en'], 'fr' => ['fr']];
    }

    #[DataProvider('localeCodes')]
    public function test_shop_page_shows_item_names_in_the_visitors_locale(string $locale): void
    {
        $this->bilingualItem();

        $this->withUnencryptedCookie('locale', $locale)->get('/shop')
            ->assertOk()
            ->assertSee($locale === 'fr' ? 'Pack de diamants' : 'Diamond pack')
            ->assertDontSee($locale === 'fr' ? 'Diamond pack' : 'Pack de diamants');
    }

    public function test_shop_page_falls_back_to_english_names(): void
    {
        $this->bilingualItem(['name' => 'Untranslated kit', 'name_fr' => null]);

        $this->withUnencryptedCookie('locale', 'fr')->get('/shop')->assertOk()->assertSee('Untranslated kit');
    }

    public function test_latest_news_api_answers_in_the_requested_locale_with_the_same_shape(): void
    {
        $this->bilingualNews();

        $this->getJson('/api/news/latest')->assertOk()->assertJsonPath('news.0.title', 'Server opening');
        $this->getJson('/api/news/latest', ['Accept-Language' => 'fr-FR'])->assertOk()
            ->assertHeader('Content-Language', 'fr')
            ->assertJsonPath('news.0.title', 'Ouverture du serveur');
        $this->getJson('/api/news/latest?locale=fr')->assertOk()
            ->assertJsonPath('news.0.title', 'Ouverture du serveur')
            ->assertJsonStructure(['news' => [['id', 'title', 'date', 'url']]]);
    }

    public function test_latest_news_api_falls_back_to_english(): void
    {
        News::factory()->create(['title' => 'English only']);

        $this->getJson('/api/news/latest?locale=fr')->assertJsonPath('news.0.title', 'English only');
    }

    public function test_shop_item_api_answers_in_the_requested_locale_without_extra_fields(): void
    {
        $item = $this->bilingualItem();

        $en = $this->getJson("/api/shop/item/{$item->id}")->assertOk()
            ->assertJsonPath('name', 'Diamond pack')
            ->assertJsonPath('description', 'Some diamonds');
        $this->assertArrayNotHasKey('name_fr', $en->json());
        $this->assertArrayNotHasKey('description_fr', $en->json());

        $this->getJson("/api/shop/item/{$item->id}", ['Accept-Language' => 'fr'])
            ->assertJsonPath('name', 'Pack de diamants')
            ->assertJsonPath('description', 'Quelques diamants');
    }

    public function test_shop_list_apis_used_by_the_launcher_answer_in_the_requested_locale(): void
    {
        $this->bilingualItem(['promo_price' => 50]);

        foreach (['/api/shop/newest/3', '/api/shop/bestSallers/3', '/api/shop/sales/3'] as $url) {
            $this->getJson($url, ['Accept-Language' => 'fr'])->assertOk()->assertJsonPath('0.name', 'Pack de diamants');
            $this->getJson($url)->assertOk()->assertJsonPath('0.name', 'Diamond pack');
        }
    }

    public function test_shop_api_falls_back_to_english(): void
    {
        $item = $this->bilingualItem(['description_fr' => '']);

        $this->getJson("/api/shop/item/{$item->id}?locale=fr")->assertJsonPath('description', 'Some diamonds');
    }

    public function test_purchase_stores_the_reward_label_in_both_languages_and_answers_in_the_buyers_locale(): void
    {
        $user = User::factory()->create(['money' => 500]);
        $item = $this->bilingualItem();

        $this->actingAs($user)->withCredentials()->withUnencryptedCookie('locale', 'fr')->postJson("/shop/buy/{$item->id}")
            ->assertOk()
            ->assertJsonPath('message', __('messages.shop.purchased', ['item' => 'Pack de diamants'], 'fr'));

        $this->assertSame(['en' => 'Diamond pack', 'fr' => 'Pack de diamants'], PendingReward::sole()->label);
    }

    private function bilingualMilestone(): Milestone
    {
        $graph = ProgressionGraph::create(['name' => 'Technology', 'name_fr' => 'Technologie', 'icon_item_id' => 'minecraft:furnace']);

        return Milestone::create([
            'name' => 'Basic machines', 'name_fr' => 'Machines de base',
            'description' => 'First steps', 'description_fr' => 'Premiers pas',
            'stage_id' => $this->stage->id, 'graph_id' => $graph->id,
            'reward_progress_points' => 10, 'icon_type' => 'tech', 'x' => 1, 'y' => 2,
        ]);
    }

    public function test_milestone_api_used_by_the_mod_answers_in_the_players_game_language(): void
    {
        $milestone = $this->bilingualMilestone();

        // The mod sends no Accept-Language from versions before ApiText: English, unchanged.
        $this->getJson("/api/milestone/get/{$milestone->id}")->assertOk()
            ->assertJsonPath('name', 'Basic machines')
            ->assertJsonPath('description', 'First steps')
            ->assertJsonPath('stage.name', 'The beginning');

        $this->getJson("/api/milestone/get/{$milestone->id}", ['Accept-Language' => 'fr-FR'])->assertOk()
            ->assertJsonPath('name', 'Machines de base')
            ->assertJsonPath('description', 'Premiers pas')
            ->assertJsonPath('stage.name', 'Le début')
            ->assertJsonPath('name_fr', 'Machines de base');
    }

    public function test_milestone_api_falls_back_to_english(): void
    {
        $milestone = $this->bilingualMilestone();
        $milestone->update(['description_fr' => null]);

        $this->getJson("/api/milestone/get/{$milestone->id}?locale=fr")->assertJsonPath('description', 'First steps');
    }

    public function test_stage_graph_apis_answer_in_the_requested_locale(): void
    {
        $this->bilingualMilestone();

        $this->getJson('/api/stages', ['Accept-Language' => 'fr'])->assertOk()
            ->assertJsonPath('milestones.0.name', 'Machines de base')
            ->assertJsonPath('graphs.0.name', 'Technologie');
        $this->getJson('/api/stages')->assertOk()
            ->assertJsonPath('milestones.0.name', 'Basic machines')
            ->assertJsonPath('graphs.0.name', 'Technology');
    }

    public function test_player_graph_api_used_by_the_mod_answers_in_the_players_game_language(): void
    {
        $this->bilingualMilestone();
        $progression = \App\Models\Progression::create(['max_stage_id' => $this->stage->id, 'completed_milestones' => []]);
        $player = User::factory()->create(['uuid' => '0123456789abcdef0123456789abcdef', 'solo_progression_id' => $progression->id, 'active_progression_id' => $progression->id]);

        $this->getJson("/api/stages/player/get/{$player->uuid}", ['Accept-Language' => 'fr-FR'])->assertOk()->assertJsonPath('graphs.0.name', 'Technologie');
        $this->getJson("/api/stages/player/get/{$player->uuid}")->assertOk()->assertJsonPath('graphs.0.name', 'Technology');
    }

    #[DataProvider('localeCodes')]
    public function test_legacy_stages_page_shows_milestone_names_in_the_visitors_locale(string $locale): void
    {
        config(['progression.viewer' => 'off']);
        $this->bilingualMilestone();

        $this->withUnencryptedCookie('locale', $locale)->get('/stages')
            ->assertOk()
            ->assertSee($locale === 'fr' ? 'Machines de base' : 'Basic machines', false)
            ->assertDontSee($locale === 'fr' ? 'Basic machines' : 'Machines de base', false);
    }
}
