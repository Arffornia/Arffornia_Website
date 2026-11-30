<?php

namespace Tests\Feature;

use App\Models\News;
use App\Models\Stage;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ToastsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create(['number' => 1]);
    }

    /** @return list<array<string, string>> */
    private function renderedToasts(TestResponse $response): array
    {
        if (! preg_match('#<script type="application/json" data-arf-toasts-initial>(.*?)</script>#s', $response->getContent(), $match)) {
            return [];
        }

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_switching_language_shows_a_toast_in_the_new_language_on_the_next_page(): void
    {
        $this->from('/news')->post('/locale', ['locale' => 'en'])->assertRedirect('/news');

        $response = $this->withCookie('locale', 'en')->get('/news');

        $this->assertSame([['type' => 'info', 'message' => 'The site is now in English.']], $this->renderedToasts($response));
    }

    public function test_a_page_without_flash_renders_the_stack_and_no_toast(): void
    {
        $response = $this->get('/');

        $response->assertOk()->assertSee('data-arf-toasts', false)->assertSee('aria-live="assertive"', false);
        $this->assertSame([], $this->renderedToasts($response));
    }

    public function test_the_flashed_toast_is_shown_once(): void
    {
        $this->from('/news')->post('/locale', ['locale' => 'fr']);
        $this->withCookie('locale', 'fr')->get('/news');

        $this->assertSame([], $this->renderedToasts($this->withCookie('locale', 'fr')->get('/news')));
    }

    public function test_admin_save_renders_a_success_toast_on_the_admin_page(): void
    {
        $admin = User::factory()->create(['role' => 'user,admin']);
        $news = News::factory()->create();

        $response = $this->actingAs($admin)->followingRedirects()->put("/admin/news/{$news->id}", [
            'title' => 'Server opening', 'content' => '<p>Hello</p>', 'imgUrl' => 'images/news/x.png',
        ]);

        $toasts = $this->renderedToasts($response);
        $this->assertSame('success', $toasts[0]['type'] ?? null);
        $this->assertSame(__('admin.saved'), $toasts[0]['message']);
    }

    public function test_validation_errors_without_an_error_toast_get_a_generic_one(): void
    {
        $admin = User::factory()->create(['role' => 'user,admin']);

        $response = $this->actingAs($admin)->from('/admin/news/create')->followingRedirects()->post('/admin/news', ['content' => 'x', 'imgUrl' => 'x.png']);

        $this->assertSame([['type' => 'error', 'message' => __('toasts.form_errors')]], $this->renderedToasts($response));
    }

    public function test_toasts_pushed_in_one_request_are_all_kept_in_order(): void
    {
        Toast::success('Granted to 2 players');
        Toast::error('Unknown players: Nobody');

        $this->assertSame([
            ['type' => 'success', 'message' => 'Granted to 2 players'],
            ['type' => 'error', 'message' => 'Unknown players: Nobody'],
        ], session('toasts'));
    }

    public function test_toasts_of_the_previous_request_are_not_flashed_again(): void
    {
        session()->flash('toasts', [['type' => 'info', 'message' => 'Old']]);
        session()->ageFlashData();

        Toast::success('New');

        $this->assertSame([['type' => 'success', 'message' => 'New']], session('toasts'));
    }

    public function test_reward_toast_keeps_its_title_and_icon(): void
    {
        Toast::reward('A vote key is waiting for you', 'Thanks for voting', 'vkey');

        $this->assertSame([['type' => 'reward', 'title' => 'Thanks for voting', 'message' => 'A vote key is waiting for you', 'icon' => 'vkey']], session('toasts'));
    }

    public function test_an_unknown_type_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Toast::push('celebration', 'Nope');
    }

    public function test_a_message_cannot_break_out_of_the_json_payload(): void
    {
        $response = $this->withSession(['toasts' => [['type' => 'success', 'message' => 'Upload `${window.pwned=1}`</script><script>window.pwned=1</script>.png']]])->get('/');

        $response->assertDontSee('</script><script>window.pwned', false);
        $this->assertSame('Upload `${window.pwned=1}`</script><script>window.pwned=1</script>.png', $this->renderedToasts($response)[0]['message']);
    }
}
