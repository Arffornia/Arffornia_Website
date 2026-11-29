<?php

namespace Tests\Unit;

use App\Support\LocalizedText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LocalizedTextTest extends TestCase
{
    /** @return array<string, array{?string, ?string, string, ?string}> */
    public static function cases(): array
    {
        return [
            'french when asked and present' => ['Hello', 'Bonjour', 'fr', 'Bonjour'],
            'english when asked and present' => ['Hello', 'Bonjour', 'en', 'Hello'],
            'french falls back to english' => ['Hello', null, 'fr', 'Hello'],
            'blank french falls back to english' => ['Hello', '  ', 'fr', 'Hello'],
            'english falls back to french' => ['', 'Bonjour', 'en', 'Bonjour'],
            'unknown locale reads english' => ['Hello', 'Bonjour', 'de', 'Hello'],
            'nothing at all' => [null, '', 'fr', null],
        ];
    }

    #[DataProvider('cases')]
    public function test_pick_returns_the_requested_locale_then_the_other_one(?string $en, ?string $fr, string $locale, ?string $expected): void
    {
        $this->assertSame($expected, LocalizedText::pick($en, $fr, $locale));
    }
}
