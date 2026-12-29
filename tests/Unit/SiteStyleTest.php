<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Owner's style rules of 2026-12-29: no card with a coloured border on one side, and no blue, cyan or teal.
 * tokens.css is a copy of Arffornia_Assets and still defines the old teal: using it is what fails here.
 */
class SiteStyleTest extends TestCase
{
    private const COOL_TOKENS = '~var\(\s*--(?:arf-color-brand-teal(?:-deep)?|arf-color-tier-[379]|arf-info[\w-]*|ui-teal|pg-teal[\w-]*)\b~';

    /** Colours a one-sided line may have: the neutral dividers between rows and columns. */
    private const DIVIDER = '~^(?:var\(--(?:arf-border|ui-b1|ui-b2|ps-track|ps-card-bg|pg-line|pg-line-soft)\)|transparent|0|none)$~';

    /**
     * @return iterable<string, array{string}>
     */
    public static function stylesheets(): iterable
    {
        $root = dirname(__DIR__, 2);
        foreach (['public/css', 'packages/progression-graph/src', 'resources/css', 'resources/views'] as $folder) {
            if (! is_dir("$root/$folder")) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$folder", \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = substr($file->getPathname(), strlen($root) + 1);
                if (preg_match('~\.(css|blade\.php)$~', $path) && $path !== 'public/css/tokens.css') {
                    yield $path => [$path];
                }
            }
        }
    }

    #[DataProvider('stylesheets')]
    public function test_no_card_has_a_coloured_border_on_one_side(string $path): void
    {
        $this->assertSame([], self::oneSidedBorders(self::read($path)), "$path: use a thin orange border all round, like the shop items");
    }

    #[DataProvider('stylesheets')]
    public function test_no_colour_is_blue_cyan_or_teal(string $path): void
    {
        $this->assertSame([], self::coolColours(self::read($path)), "$path: orange is the accent, red means danger, the rest is neutral");
    }

    public function test_no_icon_is_blue_cyan_or_teal(): void
    {
        $this->assertSame([], self::coolColours((string) file_get_contents(dirname(__DIR__, 2).'/app/View/PixelIcons.php')));
    }

    public function test_the_checks_recognise_what_they_forbid(): void
    {
        $this->assertCount(5, self::oneSidedBorders('a { box-shadow: inset 3px 0 0 var(--ui-orange); } b { border-left: 4px solid #ff7300; }
            c { box-shadow: 0 1px 2px #000, inset 0 2px 0 var(--ui-gold); } d { border-top: 1px solid var(--ui-orange); } e { border-left-color: red; }'));
        $this->assertSame([], self::oneSidedBorders('a { border-top: 1px solid var(--ui-b1); } b { box-shadow: inset 0 0 0 1px var(--ui-orange); }
            .tab { box-shadow: inset 0 -2px 0 var(--ui-orange); } c { border-left: 0; }'));
        $this->assertCount(3, self::oneSidedBorders('a { box-shadow: inset 3px 0 var(--ui-orange); } b { border-style: solid; border-width: 0 0 0 3px; }
            c { box-shadow: inset 0 2px color-mix(in srgb, var(--ui-orange) 60%, transparent); }'));
        $this->assertSame([], self::oneSidedBorders('a { border-top: 1px solid var(--arf-border); } b { box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08); }
            c { box-shadow: inset 0 4px 12px var(--ui-orange); } d { border-width: 7px 0 7px 7px; } i { height: 0; border-width: 3px 0 0; } e { box-shadow: inset 0 1px 0 #fff; }'));
        $this->assertCount(2, self::coolColours('a { color: hsl(174, 60%, 50%); background: hsla(210deg 80% 40% / 0.5); }'));
        $this->assertSame([], self::coolColours('a { color: hsl(28, 100%, 50%); background: hsl(220, 6%, 20%); }'));
        $this->assertCount(5, self::coolColours('a { color: #2fd1c1; background: rgba(47, 209, 193, 0.15); fill: #00f; stroke: var(--ui-teal); outline-color: deepskyblue; }'));
        $this->assertSame([], self::coolColours('a { color: #ff7300; background: #17663a; fill: #a99aa6; stroke: #c9a6ff; } .is-blue-print { color: #c9d0d8; }'));
    }

    private static function read(string $path): string
    {
        $text = (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
        if (str_ends_with($path, '.php')) {
            preg_match_all('~<style[^>]*>(.*?)</style>|\sstyle="([^"]*)"|\s(?:fill|stroke|stop-color)="([^"]*)"~s', $text, $found, PREG_SET_ORDER);
            $text = implode("\n", array_map(fn (array $m) => empty($m[1]) ? 'x { color: '.($m[2] ?? '').($m[3] ?? '').'; }' : $m[1], $found));
        }

        return (string) preg_replace('~/\*.*?\*/~s', '', $text);
    }

    /**
     * A tab's underline (a negative vertical inset) is not a card edge.
     *
     * @return list<string>
     */
    private static function oneSidedBorders(string $css): array
    {
        $found = [];
        preg_match_all('~border-(?:left|right|top|inline-start|inline-end|block-start)(-color)?:\s*([^;}]+)~', $css, $borders, PREG_SET_ORDER);
        foreach ($borders as [$rule, $colourOnly, $value]) {
            $value = trim($value);
            $colour = $colourOnly ? $value : (string) preg_replace('~^(?:[\d.]+(?:px)?\s+)?(?:solid|dashed|dotted)\s+~', '', $value);
            if (! preg_match(self::DIVIDER, $colour)) {
                $found[] = trim($rule);
            }
        }
        // A box without height is a drawn line, like those of the graph's legend.
        $boxes = (string) preg_replace('~\{[^{}]*(?<![-\w])height:\s*0\s*[;}][^{}]*\}?~', '{}', $css);
        preg_match_all('~border-width:\s*([^;}]+)~', $boxes, $widths, PREG_SET_ORDER);
        foreach ($widths as [$rule, $value]) {
            $sides = array_map(floatval(...), preg_split('~\s+~', trim($value)) ?: []);
            $drawn = array_filter($sides);
            // Two values name two sides each; a 1 px side is a divider.
            if (count($sides) > 2 && count($drawn) === 1 && max($drawn) >= 2) {
                $found[] = trim($rule);
            }
        }
        $length = '-?[\d.]+(?:px|rem|em)?';
        preg_match_all("~inset\s+($length)\s+($length)((?:\s+$length){0,2})\s+([^\s,;}(]+(?:\((?:[^()]|\([^()]*\))*\))?)~", $css, $shadows, PREG_SET_ORDER);
        foreach ($shadows as [$rule, $x, $y, $soft, $colour]) {
            $isEdge = ((float) $x === 0.0) !== ((float) $y === 0.0) && (float) $y >= 0 && (float) trim($soft) === 0.0;
            if ($isEdge && ! preg_match(self::DIVIDER, $colour) && ! self::isNeutral($colour)) {
                $found[] = trim($rule);
            }
        }

        return $found;
    }

    /** White, black or grey, plain or translucent: a highlight or a shade, not a coloured edge. */
    private static function isNeutral(string $colour): bool
    {
        return (bool) preg_match('~^(?:#([0-9a-f])\1\1[0-9a-f]?|#([0-9a-f]{2})\2\2(?:[0-9a-f]{2})?|rgba?\(\s*(\d+)[\s,]+\3[\s,]+\3\b.*|white|black)$~i', $colour);
    }

    /**
     * @return list<string>
     */
    private static function coolColours(string $css): array
    {
        preg_match_all(self::COOL_TOKENS, $css, $tokens);
        preg_match_all('~:[^;{}]*(?<![-\w])((?:deep|light|dark|medium|royal|dodger|steel|cornflower|midnight|navy|cadet|powder|slate)?(?:sky)?blue|cyan|aqua|teal|navy|turquoise|aquamarine)\b(?![-\w(])~', $css, $names);
        $found = [...$tokens[0], ...$names[1]];
        preg_match_all('~#([0-9a-f]{3,8})\b|rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)~i', $css, $colours, PREG_SET_ORDER);
        foreach ($colours as $c) {
            $rgb = isset($c[2]) ? [(int) $c[2], (int) $c[3], (int) $c[4]]
                : array_map(fn (string $pair) => (int) hexdec($pair), str_split(strlen($c[1]) < 6 ? (string) preg_replace('~(.)~', '$1$1', substr($c[1], 0, 3)) : substr($c[1], 0, 6), 2));
            if (self::isCool(...$rgb)) {
                $found[] = $c[0];
            }
        }
        preg_match_all('~hsla?\(\s*([\d.]+)(?:deg)?[\s,]+([\d.]+)%~i', $css, $hues, PREG_SET_ORDER);
        foreach ($hues as [$rule, $hue, $saturation]) {
            if ($hue > 160 && $hue < 250 && $saturation >= 15) {
                $found[] = $rule;
            }
        }

        return $found;
    }

    /** Hue between green-cyan and indigo, with enough colour to be seen as one: greens, violets and greys pass. */
    private static function isCool(int $r, int $g, int $b): bool
    {
        $max = max($r, $g, $b);
        $chroma = $max - min($r, $g, $b);
        if ($chroma < 24 || $chroma / max($max, 1) < 0.15) {
            return false;
        }
        $hue = match ($max) {
            $r => fmod(($g - $b) / $chroma + 6, 6),
            $g => ($b - $r) / $chroma + 2,
            default => ($r - $g) / $chroma + 4,
        } * 60;

        return $hue > 160 && $hue < 250;
    }
}
