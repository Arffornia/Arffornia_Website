<?php

namespace App\Http\Controllers;

use App\Wiki\WikiRenderer;
use App\Wiki\WikiRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;

class WikiController extends Controller
{
    public function show(?string $path = null): View
    {
        $locale = App::getLocale();
        $repository = WikiRepository::fromConfig();
        $page = $repository->page($path === null || $path === '' ? 'index' : $path, $locale);
        abort_if($page === null, 404);

        $renderer = new WikiRenderer($repository, config('wiki.icon_base'));

        return view('pages.wiki', [
            'page' => $page,
            'content' => $renderer->render($page, $locale),
            'navigation' => $this->navigation($repository, $locale),
        ]);
    }

    /**
     * @return list<array{page: \App\Wiki\WikiPage, children: list<\App\Wiki\WikiPage>}>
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
