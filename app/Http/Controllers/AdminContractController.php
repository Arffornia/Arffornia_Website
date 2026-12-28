<?php

namespace App\Http\Controllers;

use App\Contracts\ContractCalendar;
use App\Contracts\ContractCatalogue;
use App\Contracts\ContractEngine;
use App\Contracts\ContractRules;
use App\Support\Toast;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin of the weekly contract (spec 033). Nothing here is needed for the weeks to run. */
class AdminContractController extends Controller
{
    public function __construct(private readonly ContractEngine $engine, private readonly ContractCatalogue $catalogue) {}

    public function index(): View
    {
        $active = $this->engine->activePlayers();

        return view('admin.contracts', [
            'live' => $this->engine->live(),
            'next' => $this->engine->next(),
            'catalogue' => $this->catalogue->entries(),
            'active' => $active,
            'nextGoal' => ContractRules::goal($active),
            'nextOpening' => ContractCalendar::local(ContractCalendar::nextOpening(CarbonImmutable::now())),
        ]);
    }

    /** Picks a contract of the catalogue, or goes back to its order. */
    public function plan(Request $request): RedirectResponse
    {
        $key = $request->validate(['key' => ['nullable', 'string', Rule::in(array_keys($this->catalogue->entries()))]])['key'] ?? null;

        $this->engine->plan($key, $request->user());

        return $this->back($request, 'planned');
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate(['players' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('contracts.max_players')], 'live' => ['nullable', 'integer']]);
        $seenId = isset($data['live']) ? (int) $data['live'] : null;

        return $this->back($request, $this->engine->openNextNow($seenId, isset($data['players']) ? (int) $data['players'] : null) ? 'opened' : 'changed');
    }

    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate(['live' => ['required', 'integer']]);

        return $this->back($request, $this->engine->closeNow((int) $data['live']) ? 'closed' : 'changed');
    }

    private function back(Request $request, string $done): RedirectResponse
    {
        Log::info("contract.{$done}", ['seen_id' => $request->integer('live'), 'admin_id' => $request->user()?->getAuthIdentifier()]);
        $message = __("contract_admin.{$done}");
        $done === 'changed' ? Toast::error($message) : Toast::success($message);

        return redirect()->route('admin.contracts.index');
    }
}
