<?php

namespace App\Rewards\Types;

use App\Models\Cosmetic;
use Illuminate\Validation\Rule;

/**
 * A cosmetic (spec 027), published or retired (a draft is not given). The website writes the entitlement when the reward row is created; the mod's claim refreshes
 * its cache and shows the toast. No inventory slot.
 */
final class CosmeticReward implements RewardType
{
    public static function rules(): array
    {
        return ['key' => ['required', 'string', 'max:128', 'regex:'.Cosmetic::KEY_PATTERN, Rule::exists('cosmetics', 'key')->whereIn('status', [Cosmetic::STATUS_PUBLISHED, Cosmetic::STATUS_RETIRED])]];
    }

    public static function normalize(array $validated): array
    {
        return ['type' => 'cosmetic', 'key' => $validated['key']];
    }

    public static function slots(array $entry): int
    {
        return 0;
    }
}
