<?php

namespace App\Http\Controllers;

use App\Progression\PlayerStatsService;
use App\Progression\SnapshotStore;
use App\Wiki\WikiPage;
use App\Wiki\WikiRenderer;
use App\Wiki\WikiRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;

class WikiController extends Controller
{
    public function show(SnapshotStore $snapshots, ?string $path = null): View
    {
        $locale = App::getLocale();
        $repository = WikiRepository::fromConfig();
        $page = $repository->page($path === null || $path === '' ? 'index' : $path, $locale);
        abort_if($page === null, 404);

        $renderer = new WikiRenderer($repository, config('wiki.icon_base'));
        [$lead, $content] = WikiRenderer::splitLead($renderer->render($page, $locale));
        $item = $page->icon ?? ($page->itemIds[0] ?? null);
        $parent = $page->parent === null ? null : $repository->page($page->parent, $locale);
        $usedIn = $this->usedIn($repository, $page, $locale);
        $headings = $renderer->headings;
        // The page's own item gets its recipe even when the guide page does not draw it.
        $recipes = '';
        foreach ($page->itemIds as $itemId) {
            $drawn = preg_match('#<RecipeFor\b[^>]*\bid=["\']' . preg_quote($itemId, '#') . '["\']#', $page->body) === 1;
            if ($repository->recipeFor($itemId) !== null && !$drawn) {
                $recipes .= $renderer->recipeFor($itemId, $locale);
            }
        }
        if ($recipes !== '') {
            array_unshift($headings, ['id' => 'item-recipe', 'title' => __('wiki.recipe_title')]);
        }
        if ($usedIn !== []) {
            $headings[] = ['id' => 'used-in', 'title' => __('wiki.used_in.title')];
        }

        return view('pages.wiki', [
            'page' => $page,
            'lead' => $lead,
            'content' => $content,
            'recipes' => $recipes,
            'headings' => $headings,
            'item' => $item,
            'parent' => $parent,
            'mod' => $item === null ? null : self::modName(explode(':', $item)[0]),
            'size' => $renderer->structureSize,
            'unlock' => $item === null ? null : $this->unlockedBy($snapshots, $item),
            'usedIn' => $usedIn,
            'navigation' => $this->navigation($repository, $locale),
            'iconUrl' => fn (string $id) => self::iconUrl($id),
        ]);
    }

    public static function iconUrl(string $itemId): string
    {
        [$namespace, $path] = array_pad(explode(':', $itemId, 2), -2, 'minecraft');

        return url(config('wiki.icon_base') . '/' . rawurlencode($namespace) . '/' . implode('/', array_map('rawurlencode', explode('/', $path))) . '.png');
    }

    private static function modName(string $namespace): string
    {
        return match ($namespace) {
            'minecraft' => 'Minecraft',
            'ae2' => 'AE2',
            default => ucwords(str_replace('_', ' ', $namespace)),
        };
    }

    /**
     * The milestone of the published progression that unlocks the item, with what it asks.
     *
     * @return array{title: string, stage: int, items: list<array{item: string, count: int}>}|null
     */
    private function unlockedBy(SnapshotStore $snapshots, string $itemId): ?array
    {
        foreach ($snapshots->current()?->milestones ?? [] as $milestone) {
            foreach ($milestone['unlocks'] ?? [] as $unlock) {
                if (($unlock['item'] ?? null) === $itemId) {
                    return [
                        'title' => PlayerStatsService::localized($milestone['title'] ?? null) ?? $itemId,
                        'stage' => (int) ($milestone['stage'] ?? 0),
                        'items' => array_values(array_filter(array_map(
                            fn ($entry) => is_array($entry) && isset($entry['item']) ? ['item' => (string) $entry['item'], 'count' => (int) ($entry['count'] ?? 1)] : null,
                            $milestone['validation']['items'] ?? [],
                        ))),
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Recipes that take one of the page's items, with the page of their result when the guide has one.
     *
     * @return list<array{result: string, name: string, ingredients: list<string>, station: string, page: ?WikiPage}>
     */
    private function usedIn(WikiRepository $repository, WikiPage $page, string $locale): array
    {
        $rows = [];
        foreach ($page->itemIds as $itemId) {
            foreach ($repository->usedIn($itemId) as $result => $recipe) {
                $rows[$result] = [
                    'result' => $result,
                    'name' => $repository->itemName($result, $locale),
                    'ingredients' => WikiRepository::ingredientItems($recipe),
                    'station' => __('wiki.station.' . (str_contains((string) ($recipe['type'] ?? ''), 'crafting') ? 'crafting' : 'machine')),
                    'page' => $repository->pageForItem($result, $locale),
                ];
            }
        }

        return array_values($rows);
    }

    /**
     * @return list<array{page: WikiPage, children: list<WikiPage>}>
     */
    private function navigation(WikiRepository $repository, string $locale): array
    {
        $root = $repository->page('index', $locale);

        return array_map(
            fn ($section) => ['page' => $section, 'children' => $repository->children($section->path, $locale)],
            $root === null ? [] : $repository->children($root->path, $locale),
        );
    }
}
