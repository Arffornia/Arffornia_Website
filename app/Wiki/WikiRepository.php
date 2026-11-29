<?php

namespace App\Wiki;

use Illuminate\Support\Arr;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads the synced guide: pages (default language plus one translation folder), recipes and item names.
 */
class WikiRepository
{
    /** @var array<string, array<string, WikiPage>> */
    private array $pages = [];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $recipes = null;

    /** @var array<string, array<string, string>> */
    private array $names = [];

    public function __construct(private readonly string $root, private readonly array $localeFolders)
    {
    }

    public static function fromConfig(): self
    {
        return new self(config('wiki.path'), config('wiki.locale_folders'));
    }

    public function page(string $path, string $locale): ?WikiPage
    {
        return $this->pages($locale)[$path] ?? null;
    }

    /**
     * @return array<string, WikiPage> keyed by page path without extension, e.g. "multiblocks/smelter"
     */
    public function pages(string $locale): array
    {
        if (isset($this->pages[$locale])) {
            return $this->pages[$locale];
        }

        $guide = $this->root . '/guide';
        $pages = [];
        foreach ($this->markdownFiles($guide, skipTranslations: true) as $relative) {
            $pages[$relative] = $this->load($guide, $relative, $locale);
        }

        return $this->pages[$locale] = $pages;
    }

    /**
     * @return list<WikiPage>
     */
    public function children(string $parentPath, string $locale): array
    {
        $children = array_filter($this->pages($locale), fn (WikiPage $page) => $page->parent === $parentPath);
        usort($children, fn (WikiPage $a, WikiPage $b) => [$a->position, $a->navTitle] <=> [$b->position, $b->navTitle]);

        return array_values($children);
    }

    public function pageForItem(string $itemId, string $locale): ?WikiPage
    {
        foreach ($this->pages($locale) as $page) {
            if (in_array($itemId, $page->itemIds, true)) {
                return $page;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null a recipe JSON whose result is $itemId
     */
    public function recipeFor(string $itemId): ?array
    {
        return $this->recipes()[$itemId] ?? null;
    }

    /**
     * Recipes that take $itemId as an ingredient, keyed by their result.
     *
     * @return array<string, array<string, mixed>>
     */
    public function usedIn(string $itemId): array
    {
        return array_filter($this->recipes(), fn (array $recipe) => in_array($itemId, self::ingredientItems($recipe), true));
    }

    /**
     * @param array<string, mixed> $recipe
     * @return list<string> distinct ingredient item ids, tags left out
     */
    public static function ingredientItems(array $recipe): array
    {
        $ingredients = isset($recipe['pattern']) ? array_values($recipe['key'] ?? []) : ($recipe['ingredients'] ?? []);

        return array_values(array_unique(array_filter(array_map(fn ($ingredient) => is_array($ingredient) ? ($ingredient['item'] ?? null) : null, $ingredients))));
    }

    /**
     * @return array<string, array<string, mixed>> recipe JSON by result item id
     */
    private function recipes(): array
    {
        if ($this->recipes === null) {
            $this->recipes = [];
            foreach (glob($this->root . '/recipes/*.json') ?: [] as $file) {
                $recipe = json_decode((string) file_get_contents($file), true);
                $result = $recipe['result']['id'] ?? $recipe['result']['item'] ?? null;
                if (is_string($result)) {
                    $this->recipes[$result] ??= $recipe;
                }
            }
        }

        return $this->recipes;
    }

    public function itemName(string $itemId, string $locale): string
    {
        [$namespace, $path] = array_pad(explode(':', $itemId, 2), -2, 'minecraft');
        $names = $this->names[$locale] ??= $this->loadNames($locale);

        return $names["block.$namespace.$path"] ?? $names["item.$namespace.$path"]
            ?? ucwords(str_replace(['_', '/'], ' ', $path));
    }

    /**
     * @return array<string, string>
     */
    private function loadNames(string $locale): array
    {
        $file = $this->root . '/lang/' . $locale . '.json';

        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    private function load(string $guide, string $relative, string $locale): WikiPage
    {
        $folder = $this->localeFolders[$locale] ?? null;
        $file = $folder !== null && is_file("$guide/$folder/$relative.md") ? "$guide/$folder/$relative.md" : "$guide/$relative.md";
        $source = (string) file_get_contents($file);

        $meta = [];
        if (preg_match('/\A---\n(.*?)\n---\n/s', $source, $match)) {
            $meta = Yaml::parse($match[1]) ?? [];
            $source = substr($source, strlen($match[0]));
        }
        $title = preg_match('/^# (.+)$/m', $source, $heading) ? trim($heading[1]) : $relative;
        $source = preg_replace('/^# .+\n*/m', '', $source, 1);
        $parent = Arr::get($meta, 'navigation.parent');

        return new WikiPage(
            path: $relative,
            title: $title,
            body: $source,
            meta: $meta,
            parent: is_string($parent) ? preg_replace('/\.md$/', '', $parent) : null,
            position: (int) Arr::get($meta, 'navigation.position', 0),
            navTitle: (string) Arr::get($meta, 'navigation.title', $title),
            icon: Arr::get($meta, 'navigation.icon'),
            itemIds: array_values(array_map('strval', Arr::get($meta, 'item_ids', []))),
        );
    }

    /**
     * @return list<string> page paths without extension
     */
    private function markdownFiles(string $guide, bool $skipTranslations): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($guide, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $relative = substr($file->getPathname(), strlen($guide) + 1);
            if (! str_ends_with($relative, '.md') || ($skipTranslations && str_starts_with($relative, '_'))) {
                continue;
            }
            $files[] = substr($relative, 0, -3);
        }
        sort($files);

        return $files;
    }
}
