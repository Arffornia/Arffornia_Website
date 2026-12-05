<?php

namespace App\Rewards\Types;

use App\Rewards\RewardCatalog;

/**
 * One kind of reward the game server knows how to deliver. A new kind (pets, cosmetics) is a new class
 * registered in {@see RewardCatalog::TYPES}; the mod skips types it does not know yet.
 */
interface RewardType
{
    /** Laravel validation rules for the entry fields other than `type`. */
    public static function rules(): array;

    /** The entry as stored and sent to the mod, from validated input. */
    public static function normalize(array $validated): array;

    /** Inventory slots the delivered entry needs at most, or at least for a roll the mod owns (see RewardCatalog). */
    public static function slots(array $entry): int;
}
