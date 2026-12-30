<?php

namespace App\Services;

use App\Achievements\ScoreService;
use App\Cosmetics\Wardrobe;
use App\Economy\Wallet;
use App\Models\CosmeticEntitlement;
use App\Models\MoneyLedgerEntry;
use App\Models\OrbitalContract;
use App\Models\Payment;
use App\Models\PendingReward;
use App\Models\Progression;
use App\Models\Stage;
use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Brings every player back to a first join. What was won by playing goes. What was bought or given by the staff
 * stays, with the account, its rank and its roles.
 */
class PlayersResetService
{
    private const KEPT_REWARDS = [
        PendingReward::SOURCE_SHOP, PendingReward::SOURCE_PURCHASE, PendingReward::SOURCE_SUPPORTER, PendingReward::SOURCE_ADMIN,
    ];

    private const KEPT_COSMETICS = [
        CosmeticEntitlement::SOURCE_SHOP, PendingReward::SOURCE_PURCHASE, PendingReward::SOURCE_SUPPORTER, PendingReward::SOURCE_ADMIN,
    ];

    private const REAL_MONEY = [
        Wallet::REASON_PURCHASE, Wallet::REASON_REFUND, Wallet::REASON_CHARGEBACK, Wallet::REASON_CHARGEBACK_REVERSED,
    ];

    public function __construct(private readonly Wallet $wallet, private readonly ScoreService $scores, private readonly Wardrobe $wardrobe) {}

    /** @return array<string, int> what a reset would change, without writing anything */
    public function preview(): array
    {
        $this->firstStageId();
        $paid = $this->paidCosmetics();

        return array_map(fn (Builder $rows) => $rows->count(), $this->erased(array_keys($paid))) + [
            'progressions back to stage 1' => Progression::count(),
            'accounts back to zero (streaks, score, path)' => User::count(),
            'cosmetic purchases closed to undo' => count($this->undoablePurchases()),
            'balances without a matching ledger, repaired' => count($this->ledgerGaps()),
            'balances changed' => count($this->balanceChanges()),
        ];
    }

    /** @return array<string, int> */
    public function kept(): array
    {
        return [
            'accounts' => User::count(),
            'teams' => DB::table('teams')->whereNull('deleted_at')->count(),
            'payments' => Payment::count(),
            'shop purchases' => DB::table('user_sale')->count(),
            'bought or staff rewards' => PendingReward::whereIn('source', self::KEPT_REWARDS)->count(),
            'bought or staff cosmetics' => $this->keptCosmetics(array_keys($this->paidCosmetics()))->count(),
            'staff badges' => UserAchievement::where('source', UserAchievement::SOURCE_ADMIN)->count(),
        ];
    }

    /** @return array<string, int> what was changed */
    public function reset(): array
    {
        $changed = DB::transaction(function () {
            $firstStageId = $this->firstStageId();
            User::query()->orderBy('id')->lockForUpdate()->pluck('id');
            Progression::query()->orderBy('id')->lockForUpdate()->pluck('id');

            $paid = $this->paidCosmetics();
            foreach ($paid as $entitlementId => $rewardId) {
                CosmeticEntitlement::whereKey($entitlementId)->update(['source' => PendingReward::SOURCE_SUPPORTER, 'source_ref' => "pending_reward:{$rewardId}"]);
            }
            $changed = array_map(fn (Builder $rows) => $rows->delete(), $this->erased(array_keys($paid)));

            $changed['progressions back to stage 1'] = Progression::query()->update([
                'completed_milestones' => '[]',
                'current_milestone_id' => null,
                'open_stage' => null,
                'evaluated_version' => null,
                'max_stage_id' => $firstStageId,
            ]);
            $changed['accounts back to zero (streaks, score, path)'] = User::query()->update([
                'progress_point' => 0,
                'stage_id' => $firstStageId,
                'day_streak' => 0,
                'best_streak' => 0,
                'last_streak_date' => null,
                'active_path' => null,
                'path_switched_at' => null,
                'path_xp_banked' => 0,
            ]);
            $changed['cosmetic purchases closed to undo'] = CosmeticEntitlement::whereKey($this->undoablePurchases())->update(['undone_at' => now()]);
            $changed += $this->resetBalances();
            UserAchievement::query()->distinct()->pluck('user_id')->each(fn (int $userId) => $this->scores->refresh($userId));

            return $changed;
        });

        Cache::forget(HomeService::RANKINGS_CACHE_KEY);
        Log::warning('Every player was reset to a first join.', $changed);

        return $changed;
    }

    /**
     * In deletion order: a row goes before the rows it points to.
     *
     * @param  list<int>  $paidCosmetics
     * @return array<string, Builder>
     */
    private function erased(array $paidCosmetics): array
    {
        $kept = fn (string $column) => $this->keptCosmetics($paidCosmetics)->whereNull('revoked_at')
            ->whereColumn('cosmetic_entitlements.user_id', 'cosmetic_loadouts.user_id')
            ->whereColumn('cosmetic_entitlements.cosmetic_key', $column);
        $staffBadge = DB::table('user_achievements')->where('source', UserAchievement::SOURCE_ADMIN)->whereNull('revoked_at')
            ->whereColumn('user_achievements.user_id', 'user_badge_showcase.user_id')
            ->whereColumn('user_achievements.achievement_id', 'user_badge_showcase.achievement_id')
            ->whereColumn('user_achievements.level', 'user_badge_showcase.level');

        return [
            'progression_milestones' => DB::table('progression_milestones'),
            'progression_deliveries' => DB::table('progression_deliveries'),
            'progression_events' => DB::table('progression_events'),
            'milestone_user' => DB::table('milestone_user'),
            'path_level_grants' => DB::table('path_level_grants'),
            'path_xp_events' => DB::table('path_xp_events'),
            'player_paths' => DB::table('player_paths'),
            'user_badge_showcase' => DB::table('user_badge_showcase')->whereNotExists($staffBadge),
            'user_achievement_scores' => DB::table('user_achievement_scores'),
            'user_achievements' => DB::table('user_achievements')->where('source', '!=', UserAchievement::SOURCE_ADMIN),
            'achievement_progress' => DB::table('achievement_progress'),
            'achievement_stats' => DB::table('achievement_stats'),
            'orbital_contract_deliveries' => DB::table('orbital_contract_deliveries'),
            'orbital_contract_players' => DB::table('orbital_contract_players'),
            'orbital_contract_lifts' => DB::table('orbital_contract_lifts'),
            'orbital_contract_weeks' => DB::table('orbital_contract_weeks'),
            'orbital_contracts' => DB::table('orbital_contracts')->where('status', '!=', OrbitalContract::STATUS_PLANNED),
            'player_playtime' => DB::table('player_playtime'),
            'votes' => DB::table('votes'),
            'cosmetic_loadouts' => DB::table('cosmetic_loadouts')->whereNotExists($kept('cosmetic_loadouts.cosmetic_key')),
            'cosmetic_entitlements' => DB::table('cosmetic_entitlements')->whereNotIn('source', self::KEPT_COSMETICS)->whereNotIn('id', $paidCosmetics),
            'pending_rewards' => DB::table('pending_rewards')->whereNotIn('source', self::KEPT_REWARDS)
                ->whereNotIn('id', DB::table('payments')->whereNotNull('pending_reward_id')->select('pending_reward_id')),
        ];
    }

    /** @param  list<int>  $paidCosmetics */
    private function keptCosmetics(array $paidCosmetics): Builder
    {
        return DB::table('cosmetic_entitlements')
            ->where(fn (Builder $query) => $query->whereIn('source', self::KEPT_COSMETICS)->orWhereIn('id', $paidCosmetics));
    }

    /**
     * A paid supporter item that was also earned in the game carries the source of the game (Wardrobe::grant). It
     * was still paid for, so it stays and goes back to its payment.
     *
     * @return array<int, int> entitlement id => pending reward id
     */
    private function paidCosmetics(): array
    {
        $paid = [];
        $rewards = PendingReward::whereIn('id', Payment::where('status', Payment::STATUS_PAID)->whereNotNull('pending_reward_id')->select('pending_reward_id'))->get();
        foreach ($rewards as $reward) {
            $keys = array_column(array_filter($reward->contents ?? [], fn (array $entry) => $entry['type'] === 'cosmetic'), 'key');
            CosmeticEntitlement::where('user_id', $reward->user_id)->whereIn('cosmetic_key', $keys)->whereNull('revoked_at')
                ->whereNotIn('source', self::KEPT_COSMETICS)->pluck('id')
                ->each(function (int $id) use (&$paid, $reward) {
                    $paid[$id] = $reward->id;
                });
        }

        return $paid;
    }

    /**
     * The item stays and the balance starts over, so the price is no longer part of it: nothing is left to give back.
     *
     * @return list<int> entitlement ids
     */
    private function undoablePurchases(): array
    {
        return CosmeticEntitlement::where('source', CosmeticEntitlement::SOURCE_SHOP)->whereNull('undone_at')->get()
            ->filter($this->wardrobe->isUndoable(...))->pluck('id')->values()->all();
    }

    /** @return array<int, int> user id => Arffs to add or take: a new balance is the starting one plus the Arffs paid in euros */
    private function balanceChanges(): array
    {
        $paid = MoneyLedgerEntry::whereIn('reason', self::REAL_MONEY)->groupBy('user_id')->selectRaw('user_id, sum(delta) as arffs')->pluck('arffs', 'user_id');
        $start = (int) config('shop.starting_money');

        return User::query()->orderBy('id')->pluck('money', 'id')
            ->map(fn ($money, int $userId) => $start + max(0, (int) ($paid[$userId] ?? 0)) - (int) $money)
            ->filter()->all();
    }

    /** @return array<int, int> user id => Arffs the ledger misses: accounts written by hand or by a seeder */
    private function ledgerGaps(): array
    {
        $ledger = MoneyLedgerEntry::groupBy('user_id')->selectRaw('user_id, sum(delta) as arffs')->pluck('arffs', 'user_id');

        return User::query()->orderBy('id')->pluck('money', 'id')
            ->map(fn ($money, int $userId) => (int) $money - (int) ($ledger[$userId] ?? 0))
            ->filter()->all();
    }

    /** @return array<string, int> */
    private function resetBalances(): array
    {
        // A quest pays its Arffs once per ledger key: the old rows stay as history under another key, so quests pay again.
        $run = now()->format('YmdHisv');
        // Same for cosmetics; purchase numbers count these rows by reason and ref, so keep both (Wardrobe::nextPurchase).
        MoneyLedgerEntry::whereIn('reason', [Wallet::REASON_QUEST, Wallet::REASON_COSMETIC_BUY, Wallet::REASON_COSMETIC_UNDO])
            ->where(fn ($keys) => $keys->where('idempotency_key', 'like', 'quest:%')->orWhere('idempotency_key', 'like', 'cosmetic_%'))
            ->update(['idempotency_key' => DB::raw("'reset:{$run}:entry:' || id")]);

        // The balance is already there and only its row is missing, so this one does not go through the wallet.
        $gaps = $this->ledgerGaps();
        foreach ($gaps as $userId => $missing) {
            MoneyLedgerEntry::create([
                'user_id' => $userId, 'delta' => $missing, 'reason' => Wallet::REASON_ADMIN,
                'idempotency_key' => "reset:{$run}:gap:{$userId}", 'note' => 'Balance without a ledger row',
            ]);
        }

        $changes = $this->balanceChanges();
        foreach ($changes as $userId => $delta) {
            $user = User::findOrFail($userId);
            $entry = [abs($delta), Wallet::REASON_ADMIN, "reset:{$run}:user:{$userId}", null, null, 'Reset of every player'];
            $delta > 0 ? $this->wallet->credit($user, ...$entry) : $this->wallet->debit($user, ...$entry);
        }

        return ['balances without a matching ledger, repaired' => count($gaps), 'balances changed' => count($changes)];
    }

    private function firstStageId(): int
    {
        return Stage::where('number', 1)->value('id') ?? throw new RuntimeException('No stage 1: cannot reset the players.');
    }
}
