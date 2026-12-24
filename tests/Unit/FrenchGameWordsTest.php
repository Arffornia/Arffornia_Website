<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FrenchGameWordsTest extends TestCase
{
    /** Words the game does not use in French, with the one it does. */
    private const GAME_WORDS = ['palier' => 'étape', 'jalon' => 'objectif', 'caisse' => 'coffre', 'smelter' => 'Fonderie', 'lucky box' => 'boîte surprise'];

    public static function playerTexts(): array
    {
        $files = [...glob(dirname(__DIR__, 2).'/lang/fr/*.php'), ...glob(dirname(__DIR__, 2).'/resources/news/*/fr.html')];

        return array_combine(array_map(fn (string $file) => basename(dirname($file)).'/'.basename($file), $files), array_map(fn (string $file) => [$file], $files));
    }

    #[DataProvider('playerTexts')]
    public function test_french_player_text_uses_the_words_of_the_game(string $file): void
    {
        $texts = str_ends_with($file, '.php') ? collect(require $file)->flatten()->implode("\n") : strip_tags((string) file_get_contents($file));

        $found = array_filter(array_keys(self::GAME_WORDS), fn (string $word) => preg_match('/\b'.$word.'s?\b/iu', $texts) === 1);

        $this->assertSame([], array_values($found), 'Use the words of the game: '.json_encode(self::GAME_WORDS, JSON_UNESCAPED_UNICODE));
    }
}
