<?php

namespace App\Contracts;

use App\Models\OrbitalContract;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Takes the deliveries of the game server's outbox. The mod has already taken the items, so every delivery gets a
 * final answer: how many crates count and how many go back to the player. The answer is stored under the delivery's
 * id and a retry reads it again.
 */
class DeliveryDesk
{
    public const REASON_UNKNOWN_PLAYER = 'unknown_player';

    public const REASON_UNKNOWN_CONTRACT = 'unknown_contract';

    public const REASON_CLOSED = 'contract_closed';

    public function __construct(private readonly ContractEngine $engine) {}

    /**
     * @param  list<array{id: string, contract_id: int, player_uuid: string, crates: int, occurred_at: int}>  $deliveries
     * @return list<array<string, mixed>>
     */
    public function receive(array $deliveries): array
    {
        $this->engine->advance();
        $results = DB::transaction(fn () => $this->apply($deliveries), 3);
        // Crates sent late may have covered the goal in time for Monday's opening.
        $this->engine->advance();
        $this->engine->payOutstanding();

        return $results;
    }

    /**
     * @param  list<array{id: string, contract_id: int, player_uuid: string, crates: int, occurred_at: int}>  $deliveries
     * @return list<array<string, mixed>>
     */
    private function apply(array $deliveries): array
    {
        // Every call locks its contracts first, in id order: two copies of a request run one after the other, and the
        // second one finds the answers of the first.
        $contracts = OrbitalContract::whereIn('id', array_column($deliveries, 'contract_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $known = DB::table('orbital_contract_deliveries')->whereIn('delivery_id', array_column($deliveries, 'id'))->get()->keyBy('delivery_id');
        // The last row wins in pluck: the oldest account, as at login, should a UUID have two.
        $users = User::whereIn('uuid', array_column($deliveries, 'player_uuid'))->orderByDesc('id')->pluck('id', 'uuid');
        $crates = $this->playerCrates($contracts->keys()->all());
        $now = CarbonImmutable::now();

        $results = [];
        foreach ($deliveries as $delivery) {
            $contract = $contracts->get($delivery['contract_id']);
            $userId = $users->get($delivery['player_uuid']);
            $slot = $delivery['contract_id'].':'.$userId;
            $stored = $known->get($delivery['id']);
            $replayed = $stored !== null;

            if ($stored === null) {
                $at = CarbonImmutable::createFromTimestampMs($delivery['occurred_at'])->min($now);
                $answer = $this->decide($contract, $userId, $crates[$slot] ?? 0, $delivery['crates'], $at);
                $stored = (object) [
                    'delivery_id' => $delivery['id'],
                    'contract_id' => $delivery['contract_id'],
                    'user_id' => $userId,
                    'crates' => $delivery['crates'],
                    'accepted' => $answer['accepted'],
                    'reason' => $answer['reason'],
                    'occurred_at' => $at,
                    'created_at' => $now,
                ];
                DB::table('orbital_contract_deliveries')->insert((array) $stored);
                if ($answer['accepted'] > 0) {
                    $this->count($contract, (int) $userId, $answer['accepted']);
                    $crates[$slot] = ($crates[$slot] ?? 0) + $answer['accepted'];
                }
            }

            $results[] = [
                'id' => $delivery['id'],
                'replayed' => $replayed,
                'accepted' => (int) $stored->accepted,
                'returned' => (int) $stored->crates - (int) $stored->accepted,
                'reason' => $stored->reason,
                'player_crates' => $crates[$stored->contract_id.':'.$stored->user_id] ?? 0,
            ];
        }

        return $results;
    }

    /** @return array{accepted: int, reason: string|null} */
    private function decide(?OrbitalContract $contract, ?int $userId, int $playerCrates, int $crates, CarbonImmutable $at): array
    {
        $refuse = fn (string $reason) => ['accepted' => 0, 'reason' => $reason];

        if ($contract === null || $contract->opened_at === null) {
            return $refuse(self::REASON_UNKNOWN_CONTRACT);
        }
        if ($userId === null) {
            return $refuse(self::REASON_UNKNOWN_PLAYER);
        }
        if ($contract->status === OrbitalContract::STATUS_CLOSED) {
            // Brought in time, sent late: a first crate still earns the reward.
            $isTooLate = $contract->closed_at->lt(now()->subDays((int) config('contracts.late_delivery_days')));
            if ($isTooLate || $at->gt($contract->closed_at) || $playerCrates > 0) {
                return $refuse(self::REASON_CLOSED);
            }

            return ['accepted' => 1, 'reason' => $crates > 1 ? self::REASON_CLOSED : null];
        }

        return ContractRules::accept($contract->goal, $contract->delivered, $playerCrates, $crates, $at->lt($contract->share_until));
    }

    private function count(OrbitalContract $contract, int $userId, int $accepted): void
    {
        $contract->delivered += $accepted;
        $contract->save();

        $row = ['contract_id' => $contract->id, 'user_id' => $userId];
        DB::table('orbital_contract_players')->insertOrIgnore([...$row, 'crates' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('orbital_contract_players')->where($row)->increment('crates', $accepted, ['updated_at' => now()]);
    }

    /**
     * @param  list<int>  $contractIds
     * @return array<string, int> "contract:user" => crates
     */
    private function playerCrates(array $contractIds): array
    {
        return DB::table('orbital_contract_players')->whereIn('contract_id', $contractIds)->get(['contract_id', 'user_id', 'crates'])
            ->mapWithKeys(fn ($row) => [$row->contract_id.':'.$row->user_id => (int) $row->crates])->all();
    }
}
