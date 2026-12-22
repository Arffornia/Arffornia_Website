<?php

namespace App\Contracts;

use App\Models\OrbitalContract;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** What anyone may read of the live contract: counts only, never who brought what. */
class ContractBoard
{
    private const ARCHIVE_SIZE = 12;

    public function __construct(private readonly ContractEngine $engine) {}

    /** @return array{contract: array<string, mixed>|null, next_opening_at: string} */
    public function current(): array
    {
        $contract = $this->engine->live();

        return [
            'contract' => $contract === null ? null : $this->describe($contract),
            'next_opening_at' => ContractCalendar::nextOpening(CarbonImmutable::now())->toIso8601ZuluString(),
        ];
    }

    /**
     * What the page shows. A signed-in player also reads their own crates; nobody else's.
     *
     * @return array<string, mixed>
     */
    public function page(?User $viewer): array
    {
        $contract = $this->engine->live();
        $now = CarbonImmutable::now();

        return [
            'contract' => $contract,
            'players' => $contract === null ? 0 : DB::table('orbital_contract_players')->where('contract_id', $contract->id)->count(),
            'viewerCrates' => $contract === null || $viewer === null ? null
                : (int) DB::table('orbital_contract_players')->where('contract_id', $contract->id)->where('user_id', $viewer->id)->value('crates'),
            'nextLift' => $contract?->status === OrbitalContract::STATUS_OPEN ? ContractCalendar::nextLift($now)->setTimezone(config('contracts.timezone')) : null,
            'nextOpening' => ContractCalendar::nextOpening($now)->setTimezone(config('contracts.timezone')),
            'archive' => $this->archive(),
        ];
    }

    /** @return LengthAwarePaginator<int, OrbitalContract> finished contracts, newest first */
    private function archive(): LengthAwarePaginator
    {
        return OrbitalContract::where('status', OrbitalContract::STATUS_CLOSED)->whereNotNull('completed_at')
            ->select('orbital_contracts.*')
            ->selectSub(DB::table('orbital_contract_players')->whereColumn('contract_id', 'orbital_contracts.id')->selectRaw('COUNT(*)'), 'players_count')
            ->orderByDesc('completed_at')->orderByDesc('id')->paginate(self::ARCHIVE_SIZE);
    }

    /** @return array<string, mixed> */
    private function describe(OrbitalContract $contract): array
    {
        $isOpen = $contract->status === OrbitalContract::STATUS_OPEN;
        $shareApplies = $isOpen && now()->lt($contract->share_until);

        return [
            'id' => $contract->id,
            'key' => $contract->key,
            'status' => $contract->status,
            'item' => $contract->item,
            'crate_size' => $contract->crate_size,
            'name' => $contract->name,
            'brief' => $contract->brief,
            'goal' => $contract->goal,
            'delivered' => $contract->delivered,
            'lifted' => min($contract->lifted, $contract->goal),
            'hold' => $contract->hold(),
            'goal_covered' => $contract->isCovered(),
            'players' => DB::table('orbital_contract_players')->where('contract_id', $contract->id)->count(),
            'opened_at' => $contract->opened_at->toIso8601ZuluString(),
            'completed_at' => $contract->completed_at?->toIso8601ZuluString(),
            'next_lift_at' => $isOpen ? ContractCalendar::nextLift(CarbonImmutable::now())->toIso8601ZuluString() : null,
            'lift_max' => ContractRules::liftCap($contract->goal),
            'share_max' => $shareApplies ? ContractRules::share($contract->goal) : null,
            'share_until' => $contract->share_until->toIso8601ZuluString(),
            'reward' => ['contents' => $contract->reward, 'path_xp' => $contract->path_xp],
        ];
    }
}
