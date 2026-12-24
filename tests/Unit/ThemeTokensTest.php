<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * public/css/theme.css is the only place where a colour depends on the theme, and every ink it defines stays readable
 * (WCAG AA) on every surface it is used on. e2e/tests/contrast.spec.ts measures the painted pages.
 */
class ThemeTokensTest extends TestCase
{
    private const AA = 4.5;

    private const AA_LARGE = 3.0;

    /** Rules that swap a picture, not a colour. */
    private const PICTURE_SWITCHES = ['.ui-theme', '.home-tree__'];

    /** Dark tokens that were below AA before this test existed. Raise a floor or delete the line, never add one. */
    private const KNOWN_DARK = ['--ui-dim' => 3.6];

    private const INKS = [
        '--ui-text', '--ui-muted', '--ui-dim', '--ui-accent', '--ui-rank', '--ui-danger', '--ui-ok',
        '--ui-info-ink', '--ui-warning-ink', '--ui-reward-ink',
        '--ui-tag-tech', '--ui-tag-magic', '--ui-tag-storage', '--ui-tag-farming', '--ui-tag-building', '--ui-tag-combat',
        '--ui-tier-bronze', '--ui-tier-silver', '--ui-tier-gold', '--ui-tier-diamond',
        '--ui-band-uncommon', '--ui-band-rare', '--ui-band-epic', '--ui-band-legendary',
    ];

    private static function css(string $file): string
    {
        return (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 2).'/public/css/'.$file));
    }

    /**
     * @return array<string, string>
     */
    private static function tokens(string $theme): array
    {
        $start = $theme === 'dark' ? ':root,\s*\[data-theme="dark"\]' : '(?:^|\n)\[data-theme="light"\]';
        self::assertSame(1, preg_match('~'.$start.'\s*\{([^}]*)\}~', self::css('theme.css'), $block));
        preg_match_all('~(--[\w-]+):\s*([^;]+);~', $block[1], $found);

        return array_combine($found[1], $found[2]);
    }

    /**
     * @return iterable<string, array{string, string, string, float}>
     */
    public static function inksOnSurfaces(): iterable
    {
        foreach (['dark', 'light'] as $theme) {
            foreach (['--ui-bg', '--ui-s1', '--ui-s2'] as $surface) {
                foreach (self::INKS as $ink) {
                    $floor = $theme === 'dark' ? (self::KNOWN_DARK[$ink] ?? self::AA) : self::AA;
                    yield "$theme: $ink on $surface" => [$theme, $ink, $surface, $floor];
                }
                yield "$theme: --ui-accent-big on $surface" => [$theme, '--ui-accent-big', $surface, self::AA_LARGE];
            }
        }
        foreach (['--ui-bg', '--ui-s1', '--ui-s2', '--ui-s3'] as $surface) {
            yield "light: focus ring on $surface" => ['light', '--arf-focus', $surface, self::AA_LARGE];
        }
    }

    #[DataProvider('inksOnSurfaces')]
    public function test_ink_is_readable_on_the_surface(string $theme, string $ink, string $surface, float $floor): void
    {
        $tokens = self::tokens($theme);

        $ratio = self::contrast($tokens[$ink], $tokens[$surface]);

        $this->assertGreaterThanOrEqual($floor, round($ratio, 2), "$theme: $ink {$tokens[$ink]} on $surface {$tokens[$surface]}");
    }

    public function test_light_theme_gives_its_own_value_to_every_colour_of_the_dark_theme(): void
    {
        $shapes = ['--ui-panel-clip', '--ui-bevel'];
        // No drop shadow without corner-shape, so the light theme sets these inside the @supports block only.
        $lightOnlyWithCornerShape = ['--ui-btn-shadow', '--ui-btn-ghost-shadow', '--ui-banner-shadow'];

        $missing = array_diff(array_keys(self::tokens('dark')), array_keys(self::tokens('light')), $shapes, $lightOnlyWithCornerShape);

        $this->assertSame([], array_values($missing));
    }

    public function test_no_other_stylesheet_sets_a_colour_for_one_theme(): void
    {
        $offenders = [];
        foreach (self::stylesheets() as $file) {
            foreach (explode("\n", self::css($file)) as $line) {
                $isPictureSwitch = array_filter(self::PICTURE_SWITCHES, fn (string $name): bool => str_contains($line, $name)) !== [];
                if (str_contains($line, '[data-theme') && ! $isPictureSwitch) {
                    $offenders[] = $file.': '.trim($line);
                }
            }
        }

        $this->assertSame([], $offenders, 'Put the colour in public/css/theme.css under a name, for both themes.');
    }

    public function test_no_other_stylesheet_holds_the_dark_page_colour(): void
    {
        $offenders = [];
        foreach (self::stylesheets() as $file) {
            if (preg_match('~#161017|#120c13|rgba?\((?:22, ?16, ?23|18, ?13, ?20)\b~i', self::css($file), $match)) {
                $offenders[] = "$file: $match[0]";
            }
        }

        $this->assertSame([], $offenders, 'Use --ui-bg, --ui-void, --ui-photo-shade or --ui-photo-foot.');
    }

    /**
     * @return list<string>
     */
    private static function stylesheets(): array
    {
        $root = dirname(__DIR__, 2).'/public/css/';
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $name = substr($file->getPathname(), strlen($root));
            if ($file->getExtension() === 'css' && ! in_array($name, ['theme.css', 'tokens.css'], true)) {
                $files[] = $name;
            }
        }
        self::assertNotEmpty($files);

        return $files;
    }

    private static function contrast(string $ink, string $surface): float
    {
        $a = self::luminance($ink);
        $b = self::luminance($surface);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        self::assertMatchesRegularExpression('~^#[0-9a-f]{6}$~i', $hex);
        $linear = array_map(function (string $channel): float {
            $value = hexdec($channel) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
