<?php

namespace Tests\Unit;

use Illuminate\Support\Arr;
use Tests\TestCase;

/** The currency has a provisional name (owner, 2026-12-29): lang/{en,fr}/currency.php is the one place that says it. */
class CurrencyNameTest extends TestCase
{
    public function test_no_player_text_says_the_old_name(): void
    {
        $root = dirname(__DIR__, 2);
        $texts = array_map(fn (string $file) => implode("\n", array_filter(Arr::flatten(require $file), is_string(...))), glob($root.'/lang/{en,fr}/*.php', GLOB_BRACE));
        foreach (['resources/news/*/{en,fr}.html', 'resources/cosmetics/catalogue.json', 'resources/shop/catalogue.json', 'resources/achievements/catalogue.json'] as $pattern) {
            array_push($texts, ...array_map(file_get_contents(...), glob("$root/$pattern", GLOB_BRACE)));
        }

        $this->assertDoesNotMatchRegularExpression('/\bArffs?\b/', implode("\n", $texts));
    }

    public function test_no_other_language_file_writes_the_name_itself(): void
    {
        foreach (glob(dirname(__DIR__, 2).'/lang/{en,fr}/*.php', GLOB_BRACE) as $file) {
            if (basename($file) !== 'currency.php') {
                $this->assertDoesNotMatchRegularExpression('/\bcoins\b/i', (string) file_get_contents($file), "$file: use \$currency['name']");
            }
        }
    }
}
