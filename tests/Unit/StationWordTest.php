<?php

namespace Tests\Unit;

use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StationWordTest extends TestCase
{
    /** resources/wiki is left out: scripts/wiki-sync.sh copies it from the mod. */
    public static function playerTexts(): array
    {
        $root = dirname(__DIR__, 2);
        $files = [...glob($root.'/lang/{en,fr}/*.php', GLOB_BRACE), ...glob($root.'/resources/news/*/{en,fr}.html', GLOB_BRACE), $root.'/resources/achievements/catalogue.json'];

        return array_combine(array_map(fn (string $file) => substr($file, strlen($root) + 1), $files), array_map(fn (string $file) => [$file], $files));
    }

    #[DataProvider('playerTexts')]
    public function test_the_place_of_the_crates_is_called_the_station_as_in_game(string $file): void
    {
        $texts = str_ends_with($file, '.php') ? implode("\n", array_filter(Arr::flatten(require $file), is_string(...))) : (string) file_get_contents($file);

        $this->assertDoesNotMatchRegularExpression('/\bspawn\b/i', $texts, 'Say "the station" (FR "la station").');
    }
}
