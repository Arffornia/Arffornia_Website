<?php

namespace Tests\Feature\I18n;

use App\Models\News;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminContentFormsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
        $this->admin = User::factory()->create(['role' => 'user,admin']);
    }

    public function test_news_form_shows_english_and_french_fields_side_by_side(): void
    {
        $news = News::factory()->create(['title' => 'Server opening', 'title_fr' => 'Ouverture du serveur']);

        $this->actingAs($this->admin)->get("/admin/news/{$news->id}/edit")
            ->assertOk()
            ->assertSee('name="title"', false)
            ->assertSee('name="title_fr"', false)
            ->assertSee('name="content_fr"', false)
            ->assertSee('value="Server opening"', false)
            ->assertSee('value="Ouverture du serveur"', false);
    }

    public function test_admin_creates_a_news_in_both_languages(): void
    {
        $this->actingAs($this->admin)->post('/admin/news', [
            'title' => 'Server opening', 'title_fr' => 'Ouverture du serveur',
            'content' => '<p>Come</p>', 'content_fr' => '<p>Venez</p>',
            'imgUrl' => 'images/news/opening.png',
        ])->assertRedirect();

        $news = News::sole();
        $this->assertSame(['Server opening', 'Ouverture du serveur', '<p>Come</p>', '<p>Venez</p>'], [$news->title, $news->title_fr, $news->content, $news->content_fr]);
    }

    public function test_admin_may_write_a_news_only_in_french(): void
    {
        $this->actingAs($this->admin)->post('/admin/news', [
            'title_fr' => 'Ouverture', 'content_fr' => '<p>Venez</p>', 'imgUrl' => 'x.png',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Ouverture', News::sole()->localized('title', 'en'));
    }

    public function test_news_needs_a_title_in_at_least_one_language(): void
    {
        $this->actingAs($this->admin)->post('/admin/news', ['content' => 'x', 'imgUrl' => 'x.png'])
            ->assertSessionHasErrors('title');
        $this->assertSame(0, News::count());
    }

    public function test_admin_updates_the_french_text_of_a_shop_item(): void
    {
        $item = ShopItem::factory()->create(['name' => 'Diamond pack', 'description' => 'Some diamonds']);

        $this->actingAs($this->admin)->get("/admin/shop/{$item->id}/edit")
            ->assertOk()
            ->assertSee('name="name_fr"', false)
            ->assertSee('name="description_fr"', false);

        $this->actingAs($this->admin)->put("/admin/shop/{$item->id}", [
            'name' => 'Diamond pack', 'name_fr' => 'Pack de diamants',
            'description' => 'Some diamonds', 'description_fr' => 'Quelques diamants',
        ])->assertRedirect("/admin/shop/{$item->id}/edit");

        $item->refresh();
        $this->assertSame(['Pack de diamants', 'Quelques diamants', 100], [$item->name_fr, $item->description_fr, $item->real_price]);
    }

    public function test_content_forms_are_admin_only(): void
    {
        $player = User::factory()->create(['role' => 'user']);
        $item = ShopItem::factory()->create();

        $this->actingAs($player)->get('/admin/news')->assertForbidden();
        $this->actingAs($player)->post('/admin/news', ['title' => 'x', 'content' => 'x', 'imgUrl' => 'x'])->assertForbidden();
        $this->actingAs($player)->put("/admin/shop/{$item->id}", ['name' => 'x', 'description' => 'x'])->assertForbidden();
        $this->assertSame(0, News::count());
    }

    public function test_milestone_update_api_accepts_french_text(): void
    {
        $token = $this->admin->createToken('t')->plainTextToken;
        $milestone = \App\Models\Milestone::create(['name' => 'Basic', 'description' => 'First', 'stage_id' => Stage::first()->id, 'reward_progress_points' => 1, 'icon_type' => 'tech', 'x' => 0, 'y' => 0]);

        $this->withToken($token)->putJson("/api/milestones/{$milestone->id}", [
            'name' => 'Basic', 'name_fr' => 'Base', 'description' => 'First', 'description_fr' => 'Premier', 'reward_progress_points' => 1,
        ])->assertOk();

        $this->assertSame(['Base', 'Premier'], [$milestone->fresh()->name_fr, $milestone->fresh()->description_fr]);
    }
}
