<?php

namespace App\Http\Controllers;

use App\Mods\ModCatalog;
use App\Services\HomeService;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __construct(private HomeService $homeService) {}

    public function homeView(): View
    {
        return view('pages.home', [
            'stats' => $this->homeService->stats(),
            'featuredMods' => $this->homeService->featuredMods(),
            'news' => $this->homeService->news(3),
            'rankings' => $this->homeService->rankings(),
            'heroScenes' => config('site.hero_scenes'),
            'treeUrl' => in_array(config('progression.viewer'), ['fixture', 'api'], true) ? route('progression') : url('/stages'),
        ]);
    }

    public function modsView(ModCatalog $catalog): View
    {
        return view('pages.mods', [
            'mods' => $catalog->mods(),
            'tagCounts' => $catalog->tagCounts(),
            'packCount' => $catalog->packCount(),
            'others' => $catalog->others(),
        ]);
    }
}
