<?php

namespace App\Contracts;

use App\Models\OrbitalContract;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * The live contract as anyone may read it: its terms and the shared totals. No field names a player, but the totals
 * move with every delivery, so while `players` is 1, `delivered` is what that one player brought.
 */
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
     * What the home page and the contract page show. A signed-in player also reads their own share; nobody else's.
     *
     * @return array<string, mixed>
     */
    public function block(?User $viewer): array
    {
        $contract = $this->engine->live();
        $players = DB::table('orbital_contract_players')->where('contract_id', $contract?->id);
        $mine = $viewer === null ? null : (clone $players)->where('user_id', $viewer->id)->first();

        return [
            'contract' => $contract,
            'players' => $players->count(),
            'viewerCrates' => $viewer === null ? null : (int) ($mine->crates ?? 0),
            'viewerPaid' => ($mine->rewarded_at ?? null) !== null,
            'finishesAt' => $contract === null ? null : $this->finishesAt($contract),
            'isExtraWeek' => $contract !== null && $contract->opened_at->lt(ContractCalendar::opening(CarbonImmutable::now())),
            'nextOpening' => ContractCalendar::local(ContractCalendar::nextOpening(CarbonImmutable::now())),
            'nextName' => $this->engine->nextName(),
            'filled' => OrbitalContract::whereNotNull('completed_at')->count(),
        ];
    }

    /** When a covered contract ends, in Paris time: its last evening, or the Monday opening if that comes first. */
    private function finishesAt(OrbitalContract $contract): ?CarbonImmutable
    {
        if ($contract->status !== OrbitalContract::STATUS_OPEN || ! $contract->isCovered()) {
            return null;
        }
        $evenings = (int) ceil(($contract->goal - $contract->lifted) / ContractRules::liftCap($contract->goal));

        $now = CarbonImmutable::now();
        $lastLift = ContractCalendar::local(ContractCalendar::nextLift($now))->addDays($evenings - 1);

        return $lastLift->min(ContractCalendar::local(ContractCalendar::nextOpening($now)));
    }

    /** @return LengthAwarePaginator<int, OrbitalContract> completed contracts that made way for another, newest first */
    public function archive(): LengthAwarePaginator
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

        return [
            'id' => $contract->id,
            'key' => $contract->key,
            'status' => $contract->status,
            'criteria' => $contract->criteria,
            'target' => $contract->target,
            'icon' => $contract->icon,
            'task' => $contract->task,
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
            'share_max' => $isOpen ? ContractRules::share($contract->goal) : null,
            'reward' => ['contents' => $contract->reward, 'path_xp' => $contract->path_xp],
        ];
    }
}
