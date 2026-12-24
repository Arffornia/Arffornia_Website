<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** The installer of each system in the latest launcher release, so nobody has to choose among its fifteen files. */
class LauncherDownloadService
{
    private const FILES = [
        'windows' => '/\.exe$/',
        'linux_deb' => '/\.deb$/',
        'linux_appimage' => '/\.AppImage$/',
        'mac_arm' => '/arm64\.dmg$/',
        'mac_intel' => '/(?<!arm64)\.dmg$/',
    ];

    /** @return array<string, string> url per system; the release page where a file is not known */
    public function urls(): array
    {
        $found = Cache::get('launcher.downloads');
        if (! is_array($found)) {
            $found = $this->fetch();
            Cache::put('launcher.downloads', $found, $found === [] ? now()->addMinute() : now()->addMinutes(30));
        }

        return $found + array_fill_keys(array_keys(self::FILES), (string) config('site.launcher_url'));
    }

    /** @return array<string, string> */
    private function fetch(): array
    {
        try {
            $assets = Http::timeout(3)->connectTimeout(2)->get((string) config('site.launcher_release_api'))->throw()->json('assets');
        } catch (ConnectionException|RequestException) {
            return [];
        }

        $urls = [];
        foreach (is_array($assets) ? $assets : [] as $asset) {
            $url = $asset['browser_download_url'] ?? null;
            if (! is_string($url) || ! str_starts_with($url, 'https://github.com/Arffornia/')) {
                continue;
            }
            foreach (self::FILES as $system => $pattern) {
                if (preg_match($pattern, $url) === 1) {
                    $urls[$system] ??= $url;
                }
            }
        }

        return $urls;
    }
}
