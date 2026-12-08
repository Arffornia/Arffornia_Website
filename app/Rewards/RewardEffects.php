<?php

namespace App\Rewards;

use App\Economy\Wallet;
use App\Models\PendingReward;
use App\Models\User;

/** Applies the reward entries that live on the website (spec 027): `currency` to the Arffs ledger. */
final class RewardEffects
{
    /** Ledger reason per reward source; anything else is a plain `reward`. */
    private const LEDGER_REASONS = [
        PendingReward::SOURCE_PURCHASE => Wallet::REASON_PURCHASE,
        PendingReward::SOURCE_SUPPORTER => Wallet::REASON_PURCHASE,
        PendingReward::SOURCE_PATH_LEVEL => Wallet::REASON_QUEST,
        PendingReward::SOURCE_EVENT => Wallet::REASON_EVENT,
        PendingReward::SOURCE_VOTE => Wallet::REASON_VOTE,
        PendingReward::SOURCE_ADMIN => Wallet::REASON_ADMIN,
    ];

    public function __construct(private readonly Wallet $wallet) {}

    public function apply(PendingReward $reward): void
    {
        $user = null;
        foreach ($reward->contents ?? [] as $index => $entry) {
            if (($entry['type'] ?? null) === 'currency') {
                $user ??= User::findOrFail($reward->user_id);
                $this->wallet->credit(
                    $user,
                    (int) $entry['amount'],
                    self::LEDGER_REASONS[$reward->source] ?? Wallet::REASON_REWARD,
                    "reward:{$reward->id}:{$index}",
                    "pending_reward:{$reward->id}",
                );
            }
        }
    }
}
