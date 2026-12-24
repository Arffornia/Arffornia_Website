<?php

namespace Tests\Feature\News;

use App\Models\News;
use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ShowcaseNewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_showcase_writes_every_post_in_english_and_french(): void
    {
        config(['site.pack' => 'launcher']);
        $posts = require resource_path('news/showcase.php');

        $this->artisan('news:seed-showcase')->assertSuccessful();

        $this->assertSame(count($posts), News::whereNotNull('slug')->count());
        foreach ($posts as $post) {
            $news = News::where('slug', $post['slug'])->sole();
            $this->assertNotSame('', $news->content);
            $this->assertNotSame('', $news->content_fr);
            $this->assertFileExists(public_path($post['image']));
        }
    }

    public function test_the_posts_of_the_full_pack_are_neither_written_nor_shown_in_the_small_one(): void
    {
        $this->artisan('news:seed-showcase')->assertSuccessful();
        $written = News::count();
        $old = News::factory()->create(['slug' => 'season-5-progression', 'title' => 'Written before the beta']);
        News::factory()->create(['title' => 'Welcome to the beta']);

        $this->assertSame(0, $written);
        $this->get('/news')->assertSee('Welcome to the beta')->assertDontSee('Written before the beta');
        $this->get('/')->assertSee('Welcome to the beta')->assertDontSee('Written before the beta');
        $this->get("/news/{$old->id}")->assertNotFound();
        $this->getJson('/api/news/latest/5')->assertJsonCount(1);
    }

    public function test_seed_showcase_updates_in_place_when_run_again(): void
    {
        config(['site.pack' => 'launcher']);
        $this->artisan('news:seed-showcase')->assertSuccessful();
        $news = News::where('slug', 'season-5-progression')->sole();
        $news->forceFill(['title' => 'Edited by hand'])->save();

        $this->artisan('news:seed-showcase')->assertSuccessful();

        $this->assertSame(count(require resource_path('news/showcase.php')), News::count());
        $this->assertNotSame('Edited by hand', $news->fresh()->title);
    }

    public function test_showcase_bodies_survive_the_sanitizer_and_link_only_existing_images(): void
    {
        foreach (glob(resource_path('news/*/*.html')) as $file) {
            $html = file_get_contents($file);
            preg_match_all('/src="\/([^"]+)"/', $html, $sources);
            foreach ($sources[1] as $source) {
                $this->assertFileExists(public_path($source), $file);
            }
            $this->assertSame(substr_count($html, '<figure>'), substr_count(HtmlSanitizer::clean($html), '<figure>'), $file);
        }
    }

    public function test_news_page_shows_byline_reading_time_and_links_to_its_neighbours(): void
    {
        $older = News::factory()->create(['title' => 'Older post', 'created_at' => Carbon::parse('2026-11-01')]);
        $middle = News::factory()->create(['title' => 'Middle post', 'content' => '<p>'.str_repeat('word ', 450).'</p>', 'created_at' => Carbon::parse('2026-11-02')]);
        $newer = News::factory()->create(['title' => 'Newer post', 'created_at' => Carbon::parse('2026-11-03')]);

        $this->withUnencryptedCookie('locale', 'en')->get("/news/{$middle->id}")
            ->assertOk()
            ->assertSeeInOrder(['The Arffornia team', '2 November 2026', '2 min read'])
            ->assertSeeInOrder(['Newer', 'Newer post', 'Older', 'Older post'])
            ->assertSee(url("/news/{$older->id}"))
            ->assertSee(url("/news/{$newer->id}"));
    }

    public function test_french_news_page_formats_the_date_and_reading_time_in_french(): void
    {
        $news = News::factory()->create(['title' => 'Post', 'created_at' => Carbon::parse('2026-11-02')]);

        $this->withUnencryptedCookie('locale', 'fr')->get("/news/{$news->id}")
            ->assertOk()
            ->assertSee("L'équipe Arffornia")
            ->assertSee('2 novembre 2026')
            ->assertSee('1 min de lecture');
    }

    public function test_excerpt_takes_the_first_paragraph_and_never_cuts_a_word(): void
    {
        $news = new News(['content' => '<p>Smelt first, ask questions later.</p><h2>Heading</h2><p>Second</p>']);

        $this->assertSame('Smelt first, ask…', $news->excerpt(20));
    }

    public function test_a_non_numeric_news_id_is_not_found(): void
    {
        $this->get('/news/not-a-number')->assertNotFound();
    }
}
