<?php

namespace App\Economy;

use App\Models\MoneyLedgerEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * The only writer of Arffs (spec 008, 027). Every change is a `money_ledger` row with a unique idempotency key and
 * the cached balance `users.money` moves in the same transaction, under a lock on the user's row, so
 * `sum(money_ledger.delta) == users.money` holds for every account. Repeating a call with the same key returns the
 * first row and changes nothing.
 */
class Wallet
{
    public const REASON_START = 'start';

    public const REASON_LOGIN = 'login';

    public const REASON_VOTE = 'vote';

    public const REASON_QUEST = 'quest';

    public const REASON_MARKET = 'market';

    public const REASON_EVENT = 'event';

    public const REASON_REWARD = 'reward';

    public const REASON_ADMIN = 'admin';

    public const REASON_SHOP = 'shop';

    public const REASON_PURCHASE = 'purchase';

    public const REASON_COSMETIC_BUY = 'cosmetic_buy';

    public const REASON_COSMETIC_UNDO = 'cosmetic_undo';

    public const REASON_REFUND = 'refund';

    public const REASON_CHARGEBACK = 'chargeback';

    public const REASON_CHARGEBACK_REVERSED = 'chargeback_reversed';

    public const REASONS = [
        self::REASON_START, self::REASON_LOGIN, self::REASON_VOTE, self::REASON_QUEST, self::REASON_MARKET,
        self::REASON_EVENT, self::REASON_REWARD, self::REASON_ADMIN, self::REASON_SHOP, self::REASON_PURCHASE,
        self::REASON_COSMETIC_BUY, self::REASON_COSMETIC_UNDO, self::REASON_REFUND, self::REASON_CHARGEBACK,
        self::REASON_CHARGEBACK_REVERSED,
    ];

    /** Reasons allowed to take a balance below zero: money taken back after the Arffs were spent (spec 027 Refunds). */
    private const MAY_GO_NEGATIVE = [self::REASON_REFUND, self::REASON_CHARGEBACK];

    public function credit(User $user, int $amount, string $reason, string $key, ?string $ref = null, ?int $actorId = null, ?string $note = null): LedgerResult
    {
        if ($amount < 0) {
            throw new InvalidArgumentException('A credit is not negative.');
        }

        return $this->apply($user, $amount, $reason, $key, $ref, $actorId, $note);
    }

    /** @throws InsufficientArffs when the balance would drop below zero, except for refunds and chargebacks */
    public function debit(User $user, int $amount, string $reason, string $key, ?string $ref = null, ?int $actorId = null, ?string $note = null): LedgerResult
    {
        if ($amount < 0) {
            throw new InvalidArgumentException('A debit is not negative.');
        }

        return $this->apply($user, -$amount, $reason, $key, $ref, $actorId, $note);
    }

    /**
     * Credits at most what is left of a daily cap for one reason; the day starts in the reward time zone. Returns
     * null when nothing is left (no row is written).
     */
    public function creditCapped(User $user, int $amount, string $reason, string $key, int $dailyCap, ?string $ref = null): ?LedgerResult
    {
        return DB::transaction(function () use ($user, $amount, $reason, $key, $dailyCap, $ref) {
            $this->lockUser($user->id);
            if (($existing = $this->findByKey($user, $key)) !== null) {
                return $existing;
            }

            $dayStart = CarbonImmutable::now((string) config('rewards.streak.timezone'))->startOfDay()->utc();
            $earnedToday = (int) MoneyLedgerEntry::where('user_id', $user->id)
                ->where('reason', $reason)
                ->where('created_at', '>=', $dayStart)
                ->sum('delta');
            $granted = min($amount, max(0, $dailyCap - $earnedToday));

            return $granted > 0 ? $this->apply($user, $granted, $reason, $key, $ref) : null;
        });
    }

    public function balance(User $user): int
    {
        return (int) User::whereKey($user->id)->value('money');
    }

    /** @return Collection<int, MoneyLedgerEntry> newest first */
    public function history(User $user, int $limit = 20): Collection
    {
        return MoneyLedgerEntry::where('user_id', $user->id)->orderByDesc('id')->limit($limit)->get();
    }

    public function countEntries(User $user, string $reason, string $ref): int
    {
        return MoneyLedgerEntry::where('user_id', $user->id)->where('reason', $reason)->where('ref', $ref)->count();
    }

    public function entryFor(string $key): ?MoneyLedgerEntry
    {
        return MoneyLedgerEntry::where('idempotency_key', $key)->first();
    }

    private function apply(User $user, int $delta, string $reason, string $key, ?string $ref = null, ?int $actorId = null, ?string $note = null): LedgerResult
    {
        if (! in_array($reason, self::REASONS, true)) {
            throw new InvalidArgumentException("Unknown ledger reason {$reason}.");
        }
        if ($key === '' || strlen($key) > 191) {
            throw new InvalidArgumentException('The idempotency key is 1 to 191 characters.');
        }

        return DB::transaction(function () use ($user, $delta, $reason, $key, $ref, $actorId, $note) {
            $locked = $this->lockUser($user->id);
            if (($existing = $this->findByKey($user, $key, $reason, $delta)) !== null) {
                return $existing;
            }

            $balance = (int) $locked->money;
            if ($delta < 0 && $balance + $delta < 0 && ! in_array($reason, self::MAY_GO_NEGATIVE, true)) {
                throw new InsufficientArffs($balance, -$delta);
            }

            $entry = MoneyLedgerEntry::create([
                'user_id' => $user->id,
                'delta' => $delta,
                'reason' => $reason,
                'ref' => $ref,
                'idempotency_key' => $key,
                'actor_id' => $actorId,
                'note' => $note,
            ]);
            $newBalance = $balance + $delta;
            User::whereKey($user->id)->increment('money', $delta);
            $user->setAttribute('money', $newBalance);
            $user->syncOriginalAttribute('money');

            return new LedgerResult($entry, false, $newBalance);
        });
    }

    private function lockUser(int $userId): User
    {
        return User::whereKey($userId)->lockForUpdate()->firstOrFail();
    }

    /** A replay must be the same change: another account, reason or amount under one key is a caller bug. */
    private function findByKey(User $user, string $key, ?string $reason = null, ?int $delta = null): ?LedgerResult
    {
        $entry = $this->entryFor($key);
        if ($entry === null) {
            return null;
        }
        if ($entry->user_id !== $user->id) {
            throw new LogicException("Idempotency key {$key} belongs to another account.");
        }
        if (($reason !== null && $entry->reason !== $reason) || ($delta !== null && $entry->delta !== $delta)) {
            throw new LogicException("Idempotency key {$key} was used for another change.");
        }

        return new LedgerResult($entry, true, $this->balance($user));
    }
}
