<?php

namespace App\Rewards\Types;

/** A LuckPerms group added to the player's parents. */
final class RankReward implements RewardType
{
    /** Same rule as RewardEntry.GROUP in the mod: the ranks of the pack have accents and apostrophes. */
    public const GROUP_PATTERN = '/^[\p{Ll}0-9_’\'-]{1,36}$/uD';

    public static function rules(): array
    {
        return [
            'group' => ['required', 'string', 'regex:'.self::GROUP_PATTERN],
        ];
    }

    public static function normalize(array $validated): array
    {
        return ['type' => 'rank', 'group' => $validated['group']];
    }

    public static function slots(array $entry): int
    {
        return 0;
    }
}
