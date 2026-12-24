<?php

namespace Tests\Feature\News;

use App\Models\News;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DeleteNewsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private News $news;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
        $this->admin = User::factory()->create(['role' => 'user,admin']);
        $this->news = News::factory()->create(['title' => 'Test article <b>one</b>', 'title_fr' => null]);
        $this->withUnencryptedCookie('locale', 'en');
    }

    public function test_the_list_links_to_a_confirmation_that_names_the_news_and_deletes_nothing(): void
    {
        $this->actingAs($this->admin)->get('/admin/news')->assertSee(route('admin.news.delete', $this->news), false);

        $this->get("/admin/news/{$this->news->id}/delete")->assertOk()->assertSee('Test article <b>one</b>')->assertSee('This cannot be undone');

        $this->assertModelExists($this->news);
    }

    public function test_confirming_deletes_this_news_only(): void
    {
        $other = News::factory()->create();

        $this->actingAs($this->admin)->delete("/admin/news/{$this->news->id}")->assertRedirect('/admin/news');

        $this->assertModelMissing($this->news);
        $this->assertModelExists($other);
        $this->get("/news/{$this->news->id}")->assertNotFound();
    }

    #[TestWith(['get', '/delete'])]
    #[TestWith(['delete', ''])]
    public function test_a_player_is_refused(string $method, string $path): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))->{$method}("/admin/news/{$this->news->id}{$path}")->assertForbidden();

        $this->assertModelExists($this->news);
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->delete("/admin/news/{$this->news->id}")->assertRedirect(route('login'));

        $this->assertModelExists($this->news);
    }

    public function test_a_news_already_deleted_answers_not_found(): void
    {
        $this->news->delete();

        $this->actingAs($this->admin)->delete("/admin/news/{$this->news->id}")->assertNotFound();
    }
}
