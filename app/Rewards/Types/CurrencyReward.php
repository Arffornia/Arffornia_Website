<?php

namespace App\Rewards\Types;

/**
 * Arffs (spec 027). The website credits them to the ledger when the reward row is created, in the same transaction;
 * the mod only shows them. No inventory slot.
 */
final class CurrencyReward implements RewardType
{
    public const MAX_AMOUNT = 100_000;

    public static function rules(): array
    {
        return ['amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT]];
    }

    public static function normalize(array $validated): array
    {
        return ['type' => 'currency', 'amount' => (int) $validated['amount']];
    }

    public static function slots(array $entry): int
    {
        return 0;
    }
}
