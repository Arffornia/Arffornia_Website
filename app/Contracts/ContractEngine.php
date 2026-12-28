<?php

namespace App\Contracts;

use App\Models\OrbitalContract;
use App\Models\PendingReward;
use App\Models\User;
use App\Paths\PathProgress;
use App\Paths\PathRefused;
use App\Rewards\RewardGrants;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Moves the orbital contract through its week (spec 033, section 2): lifts the hold every evening, opens the next
 * contract on Monday and pays the players. Run every minute by the scheduler and before each delivery; late runs
 * catch up in order. It reads the stage players have opened and never writes a progression (ADR-0017).
 */
class ContractEngine
{
    private const OUTCOME_KEPT = 'kept';

    private const OUTCOME_OPENED = 'opened';

    public function __construct(
        private readonly ContractCatalogue $catalogue,
        private readonly RewardGrants $grants,
        private readonly PathProgress $paths,
    ) {}

    /** The contract the dock works for: open, or completed and waiting for the next Monday. */
    public function live(): ?OrbitalContract
    {
        return OrbitalContract::where('live', 1)->first();
    }

    /** Applies every lift and opening due by now. Calling it again changes nothing. */
    public function advance(): void
    {
        $now = CarbonImmutable::now();
        $opening = ContractCalendar::opening($now);

        DB::transaction(function () use ($now, $opening) {
            $live = $this->lockLive();
            if (! $this->isOpeningDue($live, $now, $opening)) {
                $this->lift($live, $now);

                return;
            }
            $this->lift($live, $opening);
            $this->decideWeek($live, $opening);
            $this->lift($this->lockLive(), $now);
        }, 3);
    }

    /**
     * An admin opens a contract now. The running one is closed and its players are paid, so nobody loses a crate.
     * Without a player count the goal follows the active players.
     */
    public function openNow(string $key, ?int $players = null, ?User $admin = null): OrbitalContract
    {
        return DB::transaction(function () use ($key, $players, $admin) {
            $this->close($this->lockLive(), ContractCalendar::localDate(now()));

            return $this->open(new OrbitalContract([...$this->catalogue->columns($key), 'created_by' => $admin?->id]), $players ?? $this->activePlayers());
        }, 3);
    }

    /**
     * The next contract, now instead of on Monday.
     *
     * @param  int|null  $seenId  the running contract the admin saw, null for none
     * @return bool false when another one runs by now: nothing changed
     */
    public function openNextNow(?int $seenId, ?int $players = null): bool
    {
        return DB::transaction(function () use ($seenId, $players) {
            $live = $this->lockLive();
            if ($live?->id !== $seenId) {
                return false;
            }
            $this->close($live, ContractCalendar::localDate(now()));
            $this->open($this->next(isForOpening: true), $players ?? $this->activePlayers());

            return true;
        }, 3);
    }

    /** Picks the catalogue entry that opens next. Null goes back to the catalogue's order. */
    public function plan(?string $key, ?User $admin = null): void
    {
        DB::transaction(function () use ($key, $admin) {
            OrbitalContract::where('status', OrbitalContract::STATUS_PLANNED)->delete();
            if ($key !== null) {
                OrbitalContract::create([...$this->catalogue->columns($key), 'status' => OrbitalContract::STATUS_PLANNED, 'created_by' => $admin?->id]);
            }
        });
    }

    /**
     * @param  int|null  $seenId  the running contract the admin saw, null to close whichever runs
     * @return bool false when it no longer runs: nothing changed
     */
    public function closeNow(?int $seenId = null): bool
    {
        return DB::transaction(function () use ($seenId) {
            $live = $this->lockLive();
            if ($seenId !== null && $live?->id !== $seenId) {
                return false;
            }
            $this->close($live, ContractCalendar::localDate(now()));

            return true;
        }, 3);
    }

    /** Players with enough playtime over the last days, today included. Playtime days are UTC days. */
    public function activePlayers(): int
    {
        return DB::query()->fromSub($this->activeIds(), 'active')->count();
    }

    /**
     * The contract Monday would open today: the one an admin picked, or the next of the catalogue, not saved yet.
     * Locked when it is about to open, so that a change of mind at that moment cannot delete it.
     */
    public function next(bool $isForOpening = false): OrbitalContract
    {
        return OrbitalContract::where('status', OrbitalContract::STATUS_PLANNED)->orderBy('id')
            ->when($isForOpening, fn ($query) => $query->lockForUpdate())->first()
            ?? new OrbitalContract($this->catalogue->columns($this->nextKey()));
    }

    /**
     * Pays every player with a crate in a completed or closed contract, or in one that did not end by its first Monday:
     * a missing friend never holds back a reward. One transaction per player, so one failure delays one player only;
     * the next run tries again.
     */
    public function payOutstanding(): int
    {
        $due = DB::table('orbital_contract_players as p')->join('orbital_contracts as c', 'c.id', '=', 'p.contract_id')
            ->where(fn ($query) => $query->whereIn('c.status', [OrbitalContract::STATUS_COMPLETED, OrbitalContract::STATUS_CLOSED])
                ->orWhere(fn ($open) => $open->where('c.status', OrbitalContract::STATUS_OPEN)->where('c.opened_at', '<', ContractCalendar::opening(now()))))
            ->whereNull('p.rewarded_at')->orderBy('p.id')->pluck('p.id');

        $paid = 0;
        foreach ($due as $id) {
            try {
                $paid += (int) DB::transaction(fn () => $this->pay((int) $id));
            } catch (\Throwable $e) {
                Log::error('Orbital contract payout failed; it will be tried again.', ['contract_player_id' => $id, 'error' => $e->getMessage()]);
            }
        }

        return $paid;
    }

    private function lockLive(): ?OrbitalContract
    {
        return OrbitalContract::where('live', 1)->lockForUpdate()->first();
    }

    /**
     * Due once a week. A week kept because crates were missing is decided again when those crates turn out to have been
     * brought before the opening: the game server sends late after an outage.
     */
    private function isOpeningDue(?OrbitalContract $live, CarbonImmutable $now, CarbonImmutable $opening): bool
    {
        if ($opening->addHours((int) config('contracts.opening_grace_hours'))->lte($now)) {
            return false;
        }
        $outcome = DB::table('orbital_contract_weeks')->where('week', ContractCalendar::week($opening))->value('outcome');

        return $outcome === null || ($outcome === self::OUTCOME_KEPT && $live !== null && $live->opened_at->lt($opening)
            && $this->broughtBefore($live, $opening) >= $live->goal);
    }

    /**
     * Counts too the crates returned because later ones, sent sooner, had already filled the goal, but never more than
     * one player's share.
     */
    private function broughtBefore(OrbitalContract $contract, CarbonImmutable $instant): int
    {
        $share = ContractRules::share($contract->goal);

        return (int) DB::table('orbital_contract_deliveries')->where('contract_id', $contract->id)
            ->where('occurred_at', '<=', $instant)->groupBy('user_id')
            ->selectRaw("SUM(accepted) as accepted, SUM(CASE WHEN reason = 'goal_covered' THEN crates ELSE accepted END) as brought")
            ->get()->sum(fn (object $player) => max((int) $player->accepted, min($share, (int) $player->brought)));
    }

    /** One lift per evening since the last one, including evenings missed while the site was down. */
    private function lift(?OrbitalContract $contract, CarbonImmutable $until): void
    {
        if ($contract === null || $contract->status !== OrbitalContract::STATUS_OPEN) {
            return;
        }
        $after = $contract->last_lift_on === null ? $contract->opened_at : ContractCalendar::lift($contract->last_lift_on->toDateString());
        foreach (ContractCalendar::liftsBetween($after, $until) as $date) {
            $this->liftCrates($contract, $date, min($contract->hold(), ContractRules::liftCap($contract->goal)));
            if ($contract->status === OrbitalContract::STATUS_COMPLETED) {
                break;
            }
        }
        $contract->save();
    }

    private function liftCrates(OrbitalContract $contract, string $date, int $crates): void
    {
        if ($crates > 0) {
            DB::table('orbital_contract_lifts')->insert([
                'contract_id' => $contract->id, 'lift_on' => $date, 'crates' => $crates, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $contract->lifted += $crates;
        $contract->last_lift_on = Carbon::parse($date);
        if ($contract->lifted >= $contract->goal) {
            $contract->fill(['status' => OrbitalContract::STATUS_COMPLETED, 'completed_at' => now()]);
        }
    }

    private function decideWeek(?OrbitalContract $live, CarbonImmutable $opening): void
    {
        $active = $this->activePlayers();
        $week = ContractCalendar::week($opening);

        // A contract opened by hand after this Monday's opening is this week's contract.
        $isThisWeeks = $live !== null && $live->opened_at->gte($opening);
        if ($live !== null && ! $isThisWeeks && $live->status === OrbitalContract::STATUS_OPEN && $active > 0) {
            // One player counts for half of the goal at most, on a lowered goal too.
            $most = (int) DB::table('orbital_contract_players')->where('contract_id', $live->id)->max('crates');
            $live->goal = min($live->goal, max(ContractRules::goal($active), 2 * $most));
            $live->save();
        }

        $hasHadTwoWeeks = $live !== null && $live->opened_at->lt(ContractCalendar::opening($opening->subDay()));
        $outcome = match (true) {
            $isThisWeeks, $live !== null && ! $live->isCovered() && ! $hasHadTwoWeeks => self::OUTCOME_KEPT,
            $active === 0 => 'empty',
            default => self::OUTCOME_OPENED,
        };
        $claimed = DB::table('orbital_contract_weeks')->insertOrIgnore([
            'week' => $week, 'outcome' => $outcome, 'active_players' => $active, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($claimed === 0 && $outcome === self::OUTCOME_OPENED) {
            $claimed = DB::table('orbital_contract_weeks')->where('week', $week)->where('outcome', self::OUTCOME_KEPT)
                ->update(['outcome' => $outcome, 'updated_at' => now()]);
        }
        if ($claimed === 0 || $outcome !== self::OUTCOME_OPENED) {
            return;
        }

        $this->close($live, $week);

        $this->open($this->next(isForOpening: true), $active);
    }

    private function open(OrbitalContract $contract, int $players): OrbitalContract
    {
        $contract->fill([
            'status' => OrbitalContract::STATUS_OPEN,
            'live' => 1,
            'active_players' => $players,
            'goal' => ContractRules::goal($players),
            'delivered' => 0,
            'lifted' => 0,
            'opened_at' => now(),
        ])->save();

        return $contract;
    }

    /** What waits in the hold of a filled contract goes up first, on $date, so it counts as filled. */
    private function close(?OrbitalContract $contract, string $date): void
    {
        if ($contract === null) {
            return;
        }
        if ($contract->status === OrbitalContract::STATUS_OPEN && $contract->isCovered()) {
            $this->liftCrates($contract, $date, $contract->hold());
        }
        $contract->fill(['status' => OrbitalContract::STATUS_CLOSED, 'live' => null, 'closed_at' => now()])->save();
    }

    private function nextKey(): string
    {
        return $this->catalogue->after($this->lastKey(), $this->activeStage());
    }

    /** The stage every active player has opened, so the next contract leaves nobody out. */
    private function activeStage(): int
    {
        return (int) (DB::query()->fromSub($this->activeIds(), 'active')
            ->join('users as u', 'u.id', '=', 'active.user_id')
            ->leftJoin('progressions as p', 'p.id', '=', 'u.active_progression_id')
            ->leftJoin('stages as s', 's.id', '=', 'p.max_stage_id')
            ->min(DB::raw('COALESCE(p.open_stage, s.number, 1)')) ?? 1);
    }

    private function activeIds(): Builder
    {
        $from = CarbonImmutable::today('UTC')->subDays((int) config('contracts.active_days') - 1);

        return DB::table('player_playtime')->where('day', '>=', $from->toDateString())
            ->groupBy('user_id')->havingRaw('SUM(seconds) >= ?', [(int) config('contracts.active_seconds')])
            ->select('user_id');
    }

    /** The last catalogue entry opened. */
    private function lastKey(): ?string
    {
        return OrbitalContract::whereNotNull('opened_at')->whereIn('key', array_keys($this->catalogue->entries()))
            ->orderByDesc('opened_at')->orderByDesc('id')->value('key');
    }

    private function pay(int $contractPlayerId): bool
    {
        $row = DB::table('orbital_contract_players')->where('id', $contractPlayerId)->lockForUpdate()->first();
        if ($row === null || $row->rewarded_at !== null) {
            return false;
        }
        $contract = OrbitalContract::findOrFail($row->contract_id);
        $user = User::findOrFail($row->user_id);
        $key = "contract:{$contract->id}:{$user->id}";

        $this->grants->queue($user, $contract->reward, PendingReward::SOURCE_CONTRACT, $key, [
            'en' => __('contract.reward_label', ['name' => $contract->name['en']], 'en'),
            'fr' => __('contract.reward_label', ['name' => $contract->name['fr']], 'fr'),
        ]);

        $path = $user->getAttribute('active_path');
        if ($path !== null && $contract->path_xp > 0) {
            try {
                $this->paths->grantXp($user, $path, $contract->path_xp, PathProgress::SOURCE_CONTRACT, $key, "contract:{$contract->id}", null);
            } catch (PathRefused $e) {
                Log::warning('Orbital contract path XP refused; the rest of the reward stands.', ['key' => $key, 'reason' => $e->reason]);
            }
        }
        DB::table('orbital_contract_players')->where('id', $row->id)->update(['rewarded_at' => now(), 'updated_at' => now()]);

        return true;
    }
}
