<?php

namespace Tests\Feature\Api;

use App\Models\News;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * GET /api/news/latest/{size} feeds the news cards of the launcher.
 */
class LauncherNewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_news_newest_first_in_the_launcher_shape(): void
    {
        News::factory()->create(['title' => 'Old', 'created_at' => Carbon::parse('2026-10-01 10:00', 'UTC')]);
        $newest = News::factory()->create([
            'title' => 'Season 2 opens',
            'content' => '<p>The gates open on Friday.</p>',
            'imgUrl' => 'images/news/season-2.webp',
            'created_at' => Carbon::parse('2026-11-20 18:30', 'UTC'),
        ]);

        $response = $this->getJson('/api/news/latest/2');

        $response->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('1.title', 'Old')
            ->assertJsonPath('0', [
                'id' => $newest->id,
                'title' => 'Season 2 opens',
                'excerpt' => 'The gates open on Friday.',
                'image_url' => url('images/news/season-2.webp'),
                'published_at' => '2026-11-20T18:30:00+00:00',
                'url' => url("/news/{$newest->id}"),
            ]);
    }

    public function test_clamps_the_size_between_one_and_ten(): void
    {
        foreach (range(1, 12) as $day) {
            News::factory()->create(['created_at' => Carbon::parse("2026-11-{$day}")]);
        }

        $this->getJson('/api/news/latest/50')->assertOk()->assertJsonCount(10);
        $this->getJson('/api/news/latest/0')->assertOk()->assertJsonCount(1);
    }

    public function test_excerpt_is_plain_text_cut_on_a_word_with_an_ellipsis(): void
    {
        News::factory()->create(['content' => '<p><strong>Big</strong> news: '.str_repeat('<em>lorem</em> [ipsum](https://x.test) ', 20).'</p><h2>Later</h2>']);

        $excerpt = $this->getJson('/api/news/latest/1')->json('0.excerpt');

        $this->assertMatchesRegularExpression('/^Big news: lorem ipsum lorem ipsum.*\S…$/u', $excerpt);
        $this->assertDoesNotMatchRegularExpression('/[<>\[\]*]|https?:/', $excerpt);
        $this->assertLessThanOrEqual(141, mb_strlen($excerpt));
    }

    public function test_urls_are_absolute_and_an_absolute_image_url_is_kept(): void
    {
        News::factory()->create(['imgUrl' => 'https://cdn.example.org/news/banner.png']);

        $item = $this->getJson('/api/news/latest/1')->json('0');

        $this->assertSame('https://cdn.example.org/news/banner.png', $item['image_url']);
        $this->assertMatchesRegularExpression('#^https?://[^/]+/news/\d+$#', $item['url']);
    }

    public function test_returns_an_empty_array_when_there_is_no_news(): void
    {
        $this->getJson('/api/news/latest/5')->assertOk()->assertExactJson([]);
    }
}
