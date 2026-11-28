<?php

namespace App\Wiki;

use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Renders the subset of GuideME Markdown that the guide uses (spec 021) to HTML.
 *
 * GuideME tags are swapped for tokens before the Markdown pass and expanded after it, so page text never
 * reaches the HTML unescaped. Tags outside the subset render as an error block and are listed in $errors.
 */
class WikiRenderer
{
    public const TAGS = ['ItemLink', 'ItemImage', 'RecipeFor', 'SubPages', 'GameScene', 'Block'];

    /** @var list<string> */
    public array $errors = [];

    /** @var array<int, string> */
    private array $tokens = [];

    public function __construct(private readonly WikiRepository $repository, private readonly string $iconBase)
    {
    }

    public function render(WikiPage $page, string $locale): string
    {
        $this->errors = [];
        $this->tokens = [];

        $body = preg_replace_callback(
            '#<GameScene\b([^>]*)>(.*?)</GameScene>#s',
            fn (array $match) => $this->token($this->scene($match[2], $locale)),
            $page->body,
        );
        $body = preg_replace_callback(
            '#<(ItemLink|ItemImage|RecipeFor|SubPages)\b([^>]*?)/>#',
            fn (array $match) => $this->token($this->tag($match[1], $this->attributes($match[2]), $page, $locale)),
            $body,
        );
        $body = preg_replace_callback(
            '#<([A-Z][A-Za-z]*)\b[^>]*>#',
            fn (array $match) => $this->token($this->error('unsupported tag ' . $match[1])),
            $body,
        );
        $body = preg_replace_callback(
            '#\]\(([^)\s:]+)\.md(\#[^)]*)?\)#',
            fn (array $match) => '](' . url('/wiki/' . $this->resolve($page->path, $match[1])) . ($match[2] ?? '') . ')',
            $body,
        );

        $converter = new GithubFlavoredMarkdownConverter(['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $html = (string) $converter->convert($body);

        $html = preg_replace_callback('#<p>WIKITOKEN(\d+)X</p>#', fn (array $match) => $this->tokens[(int) $match[1]], $html);

        return preg_replace_callback('#WIKITOKEN(\d+)X#', fn (array $match) => $this->tokens[(int) $match[1]], $html);
    }

    public function itemIcon(string $itemId, int $size = 32): string
    {
        [$namespace, $path] = array_pad(explode(':', $itemId, 2), -2, 'minecraft');
        $segments = implode('/', array_map('rawurlencode', explode('/', $path)));

        return sprintf(
            '<img class="wiki-icon" src="%s" alt="" width="%d" height="%d" loading="lazy">',
            e(url($this->iconBase . '/' . rawurlencode($namespace) . '/' . $segments . '.png')),
            $size,
            $size,
        );
    }

    private function token(string $html): string
    {
        $this->tokens[] = $html;

        return 'WIKITOKEN' . (count($this->tokens) - 1) . 'X';
    }

    private function error(string $message): string
    {
        $this->errors[] = $message;

        return '<span class="wiki-error">' . e($message) . '</span>';
    }

    /**
     * @param array<string, string> $attributes
     */
    private function tag(string $name, array $attributes, WikiPage $page, string $locale): string
    {
        $id = $attributes['id'] ?? ($name === 'SubPages' ? $page->path : null);
        if ($id === null) {
            return $this->error("$name needs an id");
        }

        return match ($name) {
            'ItemLink' => $this->itemLink($id, $locale),
            'ItemImage' => $this->itemIcon($id, 48),
            'RecipeFor' => $this->recipeFor($id, $locale),
            'SubPages' => $this->subPages(preg_replace('/\.md$/', '', $id), $locale, ($attributes['icons'] ?? '') === 'true'),
            default => $this->error("unsupported tag $name"),
        };
    }

    private function itemLink(string $itemId, string $locale): string
    {
        $name = e($this->repository->itemName($itemId, $locale));
        $target = $this->repository->pageForItem($itemId, $locale);
        $inner = $this->itemIcon($itemId, 20) . '<span>' . $name . '</span>';

        return $target === null
            ? '<span class="wiki-item">' . $inner . '</span>'
            : '<a class="wiki-item" href="' . e(url('/wiki/' . $target->path)) . '">' . $inner . '</a>';
    }

    private function recipeFor(string $itemId, string $locale): string
    {
        $recipe = $this->repository->recipeFor($itemId);
        if ($recipe === null) {
            return '<p class="wiki-recipe-missing">' . e(__('wiki.recipe_missing')) . '</p>';
        }

        $cells = '';
        if (isset($recipe['pattern'])) {
            $width = max(array_map('strlen', $recipe['pattern']));
            $cells = '<div class="wiki-grid" style="--cols:' . $width . '">';
            foreach ($recipe['pattern'] as $row) {
                foreach (str_split(str_pad($row, $width)) as $key) {
                    $cells .= $this->ingredient($recipe['key'][$key] ?? null, $locale);
                }
            }
            $cells .= '</div>';
        } else {
            $cells = '<div class="wiki-grid" style="--cols:3">';
            foreach ($recipe['ingredients'] ?? [] as $ingredient) {
                $cells .= $this->ingredient($ingredient, $locale);
            }
            $cells .= '</div>';
        }

        $count = (int) ($recipe['result']['count'] ?? 1);

        return '<div class="wiki-recipe">' . $cells . '<span class="wiki-arrow" aria-hidden="true">&rarr;</span>'
            . '<div class="wiki-slot" title="' . e($this->repository->itemName($itemId, $locale)) . '">'
            . $this->itemIcon($itemId, 40) . ($count > 1 ? '<span class="wiki-count">' . $count . '</span>' : '') . '</div></div>';
    }

    /**
     * @param array<string, string>|null $ingredient
     */
    private function ingredient(?array $ingredient, string $locale): string
    {
        $item = $ingredient['item'] ?? null;
        if ($item === null) {
            return '<div class="wiki-slot">' . (isset($ingredient['tag']) ? '<span class="wiki-tag" title="#' . e($ingredient['tag']) . '">#</span>' : '') . '</div>';
        }

        return '<div class="wiki-slot" title="' . e($this->repository->itemName($item, $locale)) . '">' . $this->itemIcon($item, 40) . '</div>';
    }

    private function subPages(string $parentPath, string $locale, bool $withIcons): string
    {
        $html = '<ul class="wiki-subpages">';
        foreach ($this->repository->children($parentPath, $locale) as $child) {
            $icon = $withIcons && $child->icon !== null ? $this->itemIcon($child->icon, 20) : '';
            $html .= '<li><a href="' . e(url('/wiki/' . $child->path)) . '">' . $icon . '<span>' . e($child->navTitle) . '</span></a></li>';
        }

        return $html . '</ul>';
    }

    /**
     * Each y of the scene becomes a grid; x runs west to east and z front to back, as in GuideME.
     */
    private function scene(string $inner, string $locale): string
    {
        preg_match_all('#<Block\b([^>]*?)/>#', $inner, $matches);
        $layers = [];
        $width = 1;
        $depth = 1;
        foreach ($matches[1] as $raw) {
            $attributes = $this->attributes($raw);
            if (! isset($attributes['id'])) {
                return $this->error('Block needs an id');
            }
            [$x, $y, $z] = [(int) ($attributes['x'] ?? 0), (int) ($attributes['y'] ?? 0), (int) ($attributes['z'] ?? 0)];
            $layers[$y][$z][$x] = $attributes['id'];
            $width = max($width, $x + 1);
            $depth = max($depth, $z + 1);
        }
        if ($layers === []) {
            return $this->error('GameScene has no Block');
        }

        ksort($layers);
        $html = '<div class="wiki-scene">';
        foreach ($layers as $y => $rows) {
            $html .= '<figure class="wiki-layer">';
            if (count($layers) > 1) {
                $html .= '<figcaption>' . e(__('wiki.layer', ['number' => $y + 1])) . '</figcaption>';
            }
            $html .= '<div class="wiki-grid wiki-grid--layer" style="--cols:' . $width . '">';
            for ($z = 0; $z < $depth; $z++) {
                for ($x = 0; $x < $width; $x++) {
                    $block = $rows[$z][$x] ?? null;
                    $html .= '<div class="wiki-slot" ' . ($block === null ? '' : 'title="' . e($this->repository->itemName($block, $locale)) . '"') . '>'
                        . ($block === null ? '' : $this->itemIcon($block, 40)) . '</div>';
                }
            }
            $html .= '</div></figure>';
        }

        return $html . '</div>';
    }

    /**
     * @return array<string, string>
     */
    private function attributes(string $raw): array
    {
        preg_match_all('/(\w+)=(?:"([^"]*)"|\{([^}]*)\})/', $raw, $matches, PREG_SET_ORDER);
        $attributes = [];
        foreach ($matches as $match) {
            $attributes[$match[1]] = ($match[2] ?? '') !== '' ? $match[2] : ($match[3] ?? '');
        }

        return $attributes;
    }

    private function resolve(string $currentPath, string $target): string
    {
        if (str_starts_with($target, '/')) {
            return ltrim($target, '/');
        }
        $segments = array_slice(explode('/', $currentPath), 0, -1);
        foreach (explode('/', $target) as $segment) {
            if ($segment === '..') {
                array_pop($segments);
            } elseif ($segment !== '.' && $segment !== '') {
                $segments[] = $segment;
            }
        }

        return implode('/', $segments);
    }
}
