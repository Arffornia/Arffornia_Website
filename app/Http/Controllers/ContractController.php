<?php

namespace App\Http\Controllers;

use App\Contracts\ContractBoard;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The public page of the orbital contract (spec 033). */
class ContractController extends Controller
{
    public function show(Request $request, ContractBoard $board): View
    {
        return view('pages.contract', $board->page($request->user()));
    }
}
