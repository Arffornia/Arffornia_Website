<?php

namespace App\Wiki;

use Illuminate\Support\Str;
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

    /** @var list<array{id: string, title: string}> the h2 of the last rendered page, for "on this page" */
    public array $headings = [];

    /** Width × depth × height of the largest structure of the last rendered page, e.g. "3 × 3 × 3". */
    public ?string $structureSize = null;

    private int $scenes = 0;

    public function __construct(private readonly WikiRepository $repository, private readonly string $iconBase) {}

    public function render(WikiPage $page, string $locale): string
    {
        $this->errors = [];
        $this->tokens = [];
        $this->headings = [];
        $this->structureSize = null;
        $this->scenes = 0;

        $body = preg_replace_callback(
            '#<GameScene\b([^>]*)>(.*?)</GameScene>#s',
            fn (array $match) => $this->token($this->scene($match[2], $locale)),
            $page->body,
        );
        // The site has no game chat to type a command in: a CommandLink keeps its label. Row and Column only place things in
        // the book, and their indent would read as a Markdown code block.
        $body = preg_replace('#<CommandLink\b[^>]*>(.*?)</CommandLink>#s', '**$1**', $body);
        $body = preg_replace_callback(
            '#<Row\b[^>]*>(.*?)</Row>#s',
            fn (array $match) => preg_replace(['#</?Column\b[^>]*>#', '#^[ \t]+#m'], '', $match[1]),
            $body,
        );
        $body = preg_replace_callback(
            '#<(ItemLink|ItemImage|RecipeFor|SubPages)\b([^>]*?)/>#',
            fn (array $match) => $this->token($this->tag($match[1], $this->attributes($match[2]), $page, $locale)),
            $body,
        );
        $body = preg_replace_callback(
            '#<([A-Z][A-Za-z]*)\b[^>]*>#',
            fn (array $match) => $this->token($this->error('unsupported tag '.$match[1])),
            $body,
        );
        $body = preg_replace_callback(
            '#\]\(([^)\s:]+)\.md(\#[^)]*)?\)#',
            fn (array $match) => ']('.url('/wiki/'.$this->resolve($page->path, $match[1])).($match[2] ?? '').')',
            $body,
        );

        $converter = new GithubFlavoredMarkdownConverter(['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $html = (string) $converter->convert($body);

        $html = preg_replace('#^\s*<h1>.*?</h1>\s*#s', '', $html, 1);
        $html = $this->anchorHeadings($html);
        $html = preg_replace_callback('#<p>WIKITOKEN(\d+)X</p>#', fn (array $match) => $this->tokens[(int) $match[1]], $html);

        return preg_replace_callback('#WIKITOKEN(\d+)X#', fn (array $match) => $this->tokens[(int) $match[1]], $html);
    }

    /**
     * The first paragraph of rendered page HTML, shown as the lead of the page head, and the rest.
     *
     * @return array{0: ?string, 1: string}
     */
    public static function splitLead(string $html): array
    {
        if (preg_match('#^\s*<p>(.*?)</p>\s*#s', $html, $match) !== 1 || str_contains($match[1], 'WIKITOKEN')) {
            return [null, $html];
        }

        return [$match[1], substr($html, strlen($match[0]))];
    }

    /** Gives every h2 and h3 an id; the h2 also feed $headings. */
    private function anchorHeadings(string $html): string
    {
        $used = [];

        return preg_replace_callback('#<h([23])>(.*?)</h\1>#s', function (array $match) use (&$used) {
            $text = trim(html_entity_decode(strip_tags(preg_replace('#WIKITOKEN\d+X#', '', $match[2])), ENT_QUOTES | ENT_HTML5));
            $base = Str::slug($text) ?: 'section';
            $id = $base;
            for ($n = 2; isset($used[$id]); $n++) {
                $id = $base.'-'.$n;
            }
            $used[$id] = true;
            if ($match[1] === '2') {
                $this->headings[] = ['id' => $id, 'title' => $text];
            }

            return '<h'.$match[1].' id="'.e($id).'">'.$match[2].'</h'.$match[1].'>';
        }, $html);
    }

    public function iconUrl(string $itemId): string
    {
        [$namespace, $path] = array_pad(explode(':', $itemId, 2), -2, 'minecraft');

        return url($this->iconBase.'/'.rawurlencode($namespace).'/'.implode('/', array_map('rawurlencode', explode('/', $path))).'.png');
    }

    public function itemIcon(string $itemId, int $size = 32): string
    {
        return sprintf(
            '<img class="wiki-icon" src="%s" alt="" width="%d" height="%d" loading="lazy">',
            e($this->iconUrl($itemId)),
            $size,
            $size,
        );
    }

    private function token(string $html): string
    {
        $this->tokens[] = $html;

        return 'WIKITOKEN'.(count($this->tokens) - 1).'X';
    }

    private function error(string $message): string
    {
        $this->errors[] = $message;

        return '<span class="wiki-error">'.e($message).'</span>';
    }

    /**
     * @param  array<string, string>  $attributes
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
        $inner = $this->itemIcon($itemId, 20).'<span>'.$name.'</span>';

        return $target === null
            ? '<span class="wiki-item">'.$inner.'</span>'
            : '<a class="wiki-item" href="'.e(url('/wiki/'.$target->path)).'">'.$inner.'</a>';
    }

    public function recipeFor(string $itemId, string $locale): string
    {
        $recipe = $this->repository->recipeFor($itemId);
        if ($recipe === null) {
            return '<p class="wiki-recipe-missing">'.e(__('wiki.recipe_missing')).'</p>';
        }

        $shaped = isset($recipe['pattern']);
        if ($shaped) {
            $width = max(array_map('strlen', $recipe['pattern']));
            $cells = '<div class="wiki-grid" style="--cols:'.$width.'">';
            foreach ($recipe['pattern'] as $row) {
                foreach (str_split(str_pad($row, $width)) as $key) {
                    $cells .= $this->ingredient($recipe['key'][$key] ?? null, $locale);
                }
            }
        } else {
            $cells = '<div class="wiki-grid" style="--cols:3">';
            foreach ($recipe['ingredients'] ?? [] as $ingredient) {
                $cells .= $this->ingredient($ingredient, $locale);
            }
        }
        $cells .= '</div>';

        $count = (int) ($recipe['result']['count'] ?? 1);
        $station = e(__('wiki.station.'.(str_contains((string) ($recipe['type'] ?? ''), 'crafting') ? 'crafting' : 'machine')));
        $totals = [];
        foreach ($shaped ? str_split(implode('', $recipe['pattern'])) : array_keys($recipe['ingredients'] ?? []) as $slot) {
            $item = $shaped ? ($recipe['key'][$slot]['item'] ?? null) : ($recipe['ingredients'][$slot]['item'] ?? null);
            if ($item !== null) {
                $totals[$item] = ($totals[$item] ?? 0) + 1;
            }
        }
        $total = implode(', ', array_map(fn (string $item, int $n) => $n.' '.e($this->repository->itemName($item, $locale)), array_keys($totals), $totals));

        return '<section class="ui-panel wiki-recipe">'
            .'<header class="wiki-recipe__h"><b>'.$station.'</b><span>'.e(__('wiki.hover_hint')).'</span></header>'
            .'<div class="wiki-recipe__body">'.$cells.'<span class="wiki-arrow" aria-hidden="true"></span>'
            .'<span class="wiki-out" title="'.e($this->repository->itemName($itemId, $locale)).'">'
            .$this->itemIcon($itemId, 128).($count > 1 ? '<span class="wiki-count">'.$count.'</span>' : '').'</span>'
            .'<dl class="wiki-recipe__meta">'
            .'<div><dt>'.e(__('wiki.recipe.station')).'</dt><dd>'.$station.'</dd></div>'
            .'<div><dt>'.e(__('wiki.recipe.shape')).'</dt><dd>'.e(__('wiki.recipe.'.($shaped ? 'shaped' : 'shapeless'))).'</dd></div>'
            .'<div><dt>'.e(__('wiki.recipe.ingredients')).'</dt><dd>'.$total.'</dd></div>'
            .'</dl></div></section>';
    }

    /**
     * @param  array<string, string>|null  $ingredient
     */
    private function ingredient(?array $ingredient, string $locale): string
    {
        $item = $ingredient['item'] ?? null;
        if ($item === null) {
            return '<div class="wiki-slot">'.(isset($ingredient['tag']) ? '<span class="wiki-tag" title="#'.e($ingredient['tag']).'">#</span>' : '').'</div>';
        }

        return '<div class="wiki-slot" title="'.e($this->repository->itemName($item, $locale)).'">'.$this->itemIcon($item, 40).'</div>';
    }

    private function subPages(string $parentPath, string $locale, bool $withIcons): string
    {
        $html = '<ul class="wiki-subpages">';
        foreach ($this->repository->children($parentPath, $locale) as $child) {
            $icon = $withIcons && $child->icon !== null ? $this->itemIcon($child->icon, 20) : '';
            $html .= '<li><a href="'.e(url('/wiki/'.$child->path)).'">'.$icon.'<span>'.e($child->navTitle).'</span></a></li>';
        }

        return $html.'</ul>';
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
        $layers = array_values($layers);
        if (count($layers) === 1) {
            return '<figure class="ui-panel wiki-layer">'.$this->layerGrid($layers[0], $width, $depth, $locale).'</figure>';
        }

        $this->structureSize = $width.' × '.$depth.' × '.count($layers);
        $scene = 'wiki-scene-'.(++$this->scenes);
        $buttons = '';
        $grids = '';
        $iso = '';
        foreach ($layers as $y => $rows) {
            $buttons .= '<input type="radio" name="'.$scene.'" id="'.$scene.'-'.$y.'" data-layer="'.$y.'"'.($y === 0 ? ' checked' : '').'>'
                .'<label class="wiki-scene__btn" for="'.$scene.'-'.$y.'" title="'.e(__('wiki.layer', ['number' => $y + 1])).'">'.($y + 1).'</label>';
            $grids .= '<div class="wiki-scene__grid" data-layer="'.$y.'">'.$this->layerGrid($rows, $width, $depth, $locale).'</div>';

            $counts = [];
            foreach ($rows as $row) {
                foreach ($row as $block) {
                    $counts[$block] = ($counts[$block] ?? 0) + 1;
                }
            }
            arsort($counts);
            $grids .= '<ul class="wiki-scene__bom" data-layer="'.$y.'">';
            foreach ($counts as $block => $n) {
                $grids .= '<li>'.$this->itemIcon($block, 128).'<span>'.e($this->repository->itemName($block, $locale)).'</span><b>'.$n.'</b></li>';
            }
            $grids .= '</ul>';

            for ($z = 0; $z < $depth; $z++) {
                for ($x = 0; $x < $width; $x++) {
                    $block = $rows[$z][$x] ?? null;
                    if ($block !== null) {
                        $iso .= '<img class="wiki-iso__block" data-layer="'.$y.'" style="--x:'.$x.';--y:'.$y.';--z:'.$z.'" src="'
                            .e($this->iconUrl($block)).'" alt="" loading="lazy">';
                    }
                }
            }
        }

        return '<div class="ui-panel ui-panel--lines wiki-scene">'
            .'<div class="wiki-scene__pick"><div class="wiki-scene__layers" role="radiogroup" aria-label="'.e(__('wiki.layers_label')).'">'.$buttons
            .'<span>'.e(__('wiki.layers_hint')).'</span></div>'.$grids.'</div>'
            .'<figure class="wiki-scene__iso" aria-hidden="true"><div class="wiki-iso" style="--cols:'.$width.';--rows:'.$depth.';--levels:'.count($layers).'">'.$iso.'</div>'
            .'<figcaption>'.e(__('wiki.exploded')).'</figcaption></figure></div>';
    }

    /** @param array<int, array<int, string>> $rows z => x => block id */
    private function layerGrid(array $rows, int $width, int $depth, string $locale): string
    {
        $html = '<div class="wiki-grid wiki-grid--layer" style="--cols:'.$width.'">';
        for ($z = 0; $z < $depth; $z++) {
            for ($x = 0; $x < $width; $x++) {
                $block = $rows[$z][$x] ?? null;
                $html .= '<div class="wiki-slot"'.($block === null ? '' : ' title="'.e($this->repository->itemName($block, $locale)).'"').'>'
                    .($block === null ? '' : $this->itemIcon($block, 128)).'</div>';
            }
        }

        return $html.'</div>';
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
