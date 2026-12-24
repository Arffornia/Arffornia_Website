<?php

namespace App\Http\Controllers;

use App\Contracts\ContractBoard;
use App\Mods\ModCatalog;
use App\Services\HomeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __construct(private HomeService $homeService) {}

    public function homeView(Request $request, ContractBoard $contracts): View
    {
        return view('pages.home', [
            'stats' => $this->homeService->stats(),
            'stages' => $this->homeService->stages(),
            'featuredMods' => $this->homeService->featuredMods(),
            'news' => $this->homeService->news(3),
            'rankings' => $this->homeService->rankings(),
            'contract' => config('contracts.enabled') ? $contracts->block($request->user()) : null,
            'heroScenes' => config('site.hero_scenes'),
            'treeUrl' => route('progression'),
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
