<?php

namespace Tests\Feature;

use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What a friend reads on a server that has just opened, with nothing in its database. */
class FirstEveningPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_news_page_without_news_says_where_they_will_be_and_links_discord(): void
    {
        $this->withUnencryptedCookie('locale', 'en')->get('/news')->assertOk()
            ->assertSee('will be announced here')
            ->assertSee('href="'.config('site.discord_url').'" class="ui-btn ui-btn--primary ui-btn--sm"', false);
    }

    public function test_the_shop_without_items_presents_the_crates_and_no_empty_item_panel(): void
    {
        $this->withUnencryptedCookie('locale', 'en')->get('/shop')->assertOk()
            ->assertSee('Streak crate')
            ->assertSee('Where the money goes')
            ->assertDontSee('data-shop-cosmetics', false)
            ->assertDontSee('item-details-panel', false);
    }

    public function test_the_shop_with_an_item_keeps_its_item_panel(): void
    {
        ShopItem::factory()->create();

        $this->withUnencryptedCookie('locale', 'en')->get('/shop')->assertOk()
            ->assertSee('item-details-panel', false);
    }

    public function test_the_closed_vote_page_shows_no_empty_leaderboard(): void
    {
        config(['site.private_beta' => true]);

        $this->get('/vote')->assertOk()->assertDontSee('leaderboards-column', false);
    }

    public function test_the_closed_vote_page_keeps_past_votes(): void
    {
        config(['site.private_beta' => true]);
        Stage::factory()->create();
        Vote::factory()->create(['user_id' => User::factory()]);

        $this->get('/vote')->assertOk()->assertSee('leaderboards-column', false);
    }
}
