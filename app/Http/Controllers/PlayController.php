<?php

namespace App\Http\Controllers;

use App\Services\LauncherDownloadService;
use Illuminate\View\View;

class PlayController extends Controller
{
    public function show(LauncherDownloadService $downloads): View
    {
        return view('pages.play', ['downloads' => $downloads->urls(), 'privateBeta' => (bool) config('site.private_beta')]);
    }
}
