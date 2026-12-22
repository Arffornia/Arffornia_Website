<?php

namespace App\Http\Controllers;

use App\Contracts\ContractCalendar;
use App\Contracts\ContractCatalogue;
use App\Contracts\ContractEngine;
use App\Contracts\ContractRules;
use App\Support\Toast;
use App\Wiki\WikiRepository;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin of the orbital contract (spec 033). Nothing here is needed for the weeks to run. */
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
            'nextOpening' => ContractCalendar::nextOpening(CarbonImmutable::now())->setTimezone(config('contracts.timezone')),
        ]);
    }

    /** Picks a contract of the catalogue, or goes back to its order. */
    public function plan(Request $request): RedirectResponse
    {
        $key = $request->validate(['key' => ['nullable', 'string', Rule::in(array_keys($this->catalogue->entries()))]])['key'] ?? null;

        $this->engine->plan($key === null ? null : $this->catalogue->columns($key), $request->user());

        return $this->back('planned');
    }

    /** A contract outside the catalogue. */
    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:80'],
            'name_fr' => ['required', 'string', 'max:80'],
            'brief_en' => ['required', 'string', 'max:240'],
            'brief_fr' => ['required', 'string', 'max:240'],
            'item' => ['required', 'string', 'max:128', $this->knownItem()],
            'crate_size' => ['required', 'integer', 'min:1', 'max:2304'],
            'decor' => ['required', 'string', 'max:128', $this->knownItem()],
        ]);

        $this->engine->plan($this->catalogue->columnsOf([
            'key' => 'custom',
            'item' => $data['item'],
            'crate_size' => (int) $data['crate_size'],
            'decor' => $data['decor'],
            'name' => ['en' => $data['name_en'], 'fr' => $data['name_fr']],
            'brief' => ['en' => $data['brief_en'], 'fr' => $data['brief_fr']],
        ]), $request->user());

        return $this->back('planned');
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate(['players' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('contracts.max_players')]]);

        $this->engine->openNow(players: isset($data['players']) ? (int) $data['players'] : null);

        return $this->back('opened');
    }

    public function close(): RedirectResponse
    {
        $this->engine->closeNow();

        return $this->back('closed');
    }

    /** An id with a typo would open a contract nobody can fill, and a reward the game cannot give. */
    private function knownItem(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! is_string($value) || ! str_contains($value, ':') || WikiRepository::fromConfig()->knownItemName($value, 'en') === null) {
                $fail(__('contract_admin.unknown_item'));
            }
        };
    }

    private function back(string $done): RedirectResponse
    {
        Toast::success(__("contract_admin.{$done}"));

        return redirect()->route('admin.contracts.index');
    }
}
