<?php

namespace Tests\Feature;

use App\Models\Stage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocaleQueryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Stage::factory()->create();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function queryLocales(): array
    {
        return ['en' => ['en', 'en'], 'fr' => ['fr', 'fr'], 'upper case' => ['EN', 'en']];
    }

    #[DataProvider('queryLocales')]
    public function test_query_locale_renders_the_page_in_that_locale(string $query, string $locale): void
    {
        $response = $this->withUnencryptedCookie('locale', $locale === 'en' ? 'fr' : 'en')->get('/?locale=' . $query);

        $response->assertOk();
        $response->assertSee('<html lang="' . $locale . '"', false);
    }

    public function test_query_locale_is_stored_in_the_cookie_like_the_switch(): void
    {
        $response = $this->get('/?locale=en');

        $response->assertPlainCookie('locale', 'en');
    }

    public function test_query_locale_wins_over_accept_language(): void
    {
        $response = $this->withHeader('Accept-Language', 'fr-FR')->get('/?locale=en');

        $response->assertSee('<html lang="en"', false);
    }

    public function test_page_does_not_redirect_on_query_locale(): void
    {
        $response = $this->get('/news?locale=fr');

        $response->assertOk();
    }

    public function test_unsupported_query_locale_is_ignored(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'en')->get('/?locale=de');

        $response->assertSee('<html lang="en"', false);
        $response->assertCookieMissing('locale');
    }

    public function test_array_query_locale_is_ignored(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'fr')->get('/?locale[]=en');

        $response->assertSee('<html lang="fr"', false);
    }

    public function test_matching_cookie_is_not_set_again(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'fr')->get('/?locale=fr');

        $response->assertCookieMissing('locale');
    }

    public function test_api_query_locale_still_wins_and_stores_nothing(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'fr')->getJson('/api/news/latest?locale=en');

        $response->assertHeader('Content-Language', 'en');
        $response->assertCookieMissing('locale');
    }
}
