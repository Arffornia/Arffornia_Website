<?php

namespace App\Economy;

/** What a price means in play time, from the estimate of config/shop.php. */
final class QuestEffort
{
    public static function hours(int $price): int
    {
        return max(1, (int) round($price / config('shop.quest_pay_per_hour')));
    }
}
