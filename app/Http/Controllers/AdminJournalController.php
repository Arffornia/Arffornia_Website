<?php

namespace App\Http\Controllers;

use App\Recap\Evening;
use App\Recap\EveningJournal;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/** The journal of an evening, ready to copy in both languages. It sends nothing. */
class AdminJournalController extends Controller
{
    public function __invoke(Request $request, EveningJournal $journal): View
    {
        $data = $request->validate(['from' => ['nullable', 'string', 'max:16'], 'to' => ['nullable', 'string', 'max:16']]);
        $error = null;
        try {
            $evening = Evening::of($data['from'] ?? null, $data['to'] ?? null);
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
            $evening = null;
        }

        return view('admin.journal', [
            'from' => $evening === null ? $data['from'] ?? '' : Evening::local($evening->from)->format('Y-m-d\TH:i'),
            'to' => $evening === null ? $data['to'] ?? '' : Evening::local($evening->to)->format('Y-m-d\TH:i'),
            'error' => $error,
            'texts' => $evening === null ? [] : ['fr' => $journal->text($evening, 'fr'), 'en' => $journal->text($evening, 'en')],
        ]);
    }
}
