<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Branded error pages (resources/views/errors): site design, visitor's locale even where the `web` group
 * did not run, JSON kept for the API.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_url_shows_the_french_404_with_the_locale_cookie(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'fr')->get('/nope-xyz');

        $response->assertNotFound();
        $response->assertSee('<html lang="fr"', false);
        $response->assertSee('Perdu dans les grottes');
    }

    public function test_unknown_url_shows_the_english_404_from_accept_language(): void
    {
        $response = $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get('/nope-xyz');

        $response->assertNotFound();
        $response->assertSee('<html lang="en"', false);
        $response->assertSee('Lost in the caves');
    }

    public function test_locale_cookie_wins_over_accept_language_on_the_404(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'fr')->withHeader('Accept-Language', 'en-US')->get('/nope-xyz');

        $response->assertSee('<html lang="fr"', false);
    }

    public function test_404_falls_back_to_the_configured_default_locale(): void
    {
        config(['app.web_default_locale' => 'fr']);

        $response = $this->withHeader('Accept-Language', 'de-DE')->get('/nope-xyz');

        $response->assertSee('<html lang="fr"', false);
    }

    public function test_404_links_home_and_to_the_wiki(): void
    {
        $response = $this->withHeader('Accept-Language', 'en')->get('/nope-xyz');

        $response->assertSee('href="' . url('/') . '" class="ui-btn ui-btn--primary"', false);
        $response->assertSee('href="' . url('/wiki') . '" class="ui-btn ui-btn--ghost"', false);
    }

    public function test_404_without_a_session_shows_the_guest_navbar(): void
    {
        $response = $this->withHeader('Accept-Language', 'en')->get('/nope-xyz');

        $response->assertSee('data-site-header', false);
        $response->assertSee(route('login'), false);
    }

    public function test_language_switch_on_a_sessionless_404_reloads_the_page_with_the_locale_query(): void
    {
        $response = $this->withHeader('Accept-Language', 'en')->get('/nope-xyz');

        $response->assertSee('action="' . url('/nope-xyz') . '" method="GET"', false);
        $response->assertDontSee('name="_token"', false);
    }

    public function test_locale_query_switches_the_404_language(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'fr')->get('/nope-xyz?locale=en');

        $response->assertSee('<html lang="en"', false);
        $response->assertSee('Lost in the caves');
    }

    public function test_unknown_api_route_still_returns_json(): void
    {
        $response = $this->getJson('/api/nope-xyz');

        $response->assertNotFound();
        $response->assertHeader('Content-Type', 'application/json');
        $response->assertJsonStructure(['message']);
    }

    public function test_forbidden_page_renders_in_the_visitor_locale(): void
    {
        Route::middleware('web')->get('/_test/forbidden', fn () => abort(403));

        $response = $this->withUnencryptedCookie('locale', 'fr')->get('/_test/forbidden');

        $response->assertForbidden();
        $response->assertSee('<html lang="fr"', false);
        $response->assertSee('Ce coffre est verrouillé');
        $response->assertSee('data-site-header', false);
    }

    public function test_page_expired_page_renders(): void
    {
        Route::middleware('web')->get('/_test/expired', fn () => abort(419));

        $response = $this->withHeader('Accept-Language', 'en')->get('/_test/expired');

        $response->assertStatus(419);
        $response->assertSee('This page took a nap');
    }

    public function test_server_error_page_has_no_dynamic_navbar(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('boom'));

        $response = $this->withUnencryptedCookie('locale', 'en')->get('/_test/boom');

        $response->assertStatus(500);
        $response->assertSee('A creeper got into the server room');
        $response->assertDontSee('data-site-header', false);
    }

    public function test_server_error_page_follows_the_locale_cookie(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('boom'));

        $response = $this->withUnencryptedCookie('locale', 'fr')->get('/_test/boom');

        $response->assertSee('<html lang="fr"', false);
    }

    public function test_maintenance_page_renders_in_the_visitor_locale(): void
    {
        $this->app->maintenanceMode()->activate([]);

        $response = $this->withUnencryptedCookie('locale', 'fr')->get('/');

        $this->app->maintenanceMode()->deactivate();
        $response->assertStatus(503);
        $response->assertSee('Chantier en cours');
    }

    public function test_other_client_errors_use_the_generic_page(): void
    {
        Route::middleware('web')->get('/_test/gone', fn () => abort(410));

        $response = $this->withHeader('Accept-Language', 'en')->get('/_test/gone');

        $response->assertStatus(410);
        $response->assertSee('That did not work');
    }
}
