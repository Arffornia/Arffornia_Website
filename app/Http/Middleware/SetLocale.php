<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the website locale: `?locale=en|fr`, then explicit choice (cookie), then Accept-Language, then the
 * configured default. A valid `?locale=` is also stored in the cookie, like the EN/FR switch, so links opened
 * from the game keep the player's language on the next pages.
 * Registered on the `web` group; API routes use SetApiLocale (same order, default `en`, nothing stored).
 */
class SetLocale
{
    public const COOKIE = 'locale';

    public const QUERY = 'locale';

    /** Request attribute set once this middleware has chosen the locale (see the error pages in bootstrap/app.php). */
    public const RESOLVED = 'locale.resolved';

    private const COOKIE_MINUTES = 60 * 24 * 365;

    public function handle(Request $request, Closure $next): Response
    {
        $fromQuery = self::fromQuery($request);
        App::setLocale($fromQuery ?? self::resolve($request));
        $request->attributes->set(self::RESOLVED, true);

        /** @var Response $response */
        $response = $next($request);
        if ($fromQuery !== null && $request->cookie(self::COOKIE) !== $fromQuery) {
            $response->headers->setCookie(cookie(self::COOKIE, $fromQuery, self::COOKIE_MINUTES));
        }

        return $response;
    }

    public static function resolve(Request $request): string
    {
        return self::fromQuery($request) ?? self::negotiate($request, config('app.web_default_locale', 'fr'));
    }

    /**
     * The supported locale named by `?locale=`, case-insensitive, or null.
     */
    public static function fromQuery(Request $request): ?string
    {
        $query = $request->query(self::QUERY);
        if (! is_string($query)) {
            return null;
        }

        $locale = strtolower($query);

        return in_array($locale, self::supported(), true) ? $locale : null;
    }

    /**
     * Cookie, then Accept-Language, then $default (or the fallback locale if $default is not supported).
     */
    public static function negotiate(Request $request, ?string $default): string
    {
        $supported = self::supported();

        $chosen = $request->cookie(self::COOKIE);
        if (is_string($chosen) && in_array($chosen, $supported, true)) {
            return $chosen;
        }

        foreach ($request->getLanguages() as $language) {
            // "fr_CA" / "en_US" -> "fr" / "en"
            $primary = strtolower(explode('_', $language)[0]);
            if (in_array($primary, $supported, true)) {
                return $primary;
            }
        }

        return in_array($default, $supported, true) ? $default : config('app.fallback_locale', 'en');
    }

    /**
     * @return array<int, string>
     */
    public static function supported(): array
    {
        return config('app.supported_locales', ['en', 'fr']);
    }
}
