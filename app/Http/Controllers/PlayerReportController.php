<?php

namespace App\Http\Controllers;

use App\Services\PlayerReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PlayerReportController extends Controller
{
    public function index(Request $request, PlayerReportService $reports): View
    {
        return view('pages.users.reports', ['reports' => $reports->of($request->user())]);
    }
}
