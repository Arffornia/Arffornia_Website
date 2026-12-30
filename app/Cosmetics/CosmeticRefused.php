<?php

namespace App\Cosmetics;

use RuntimeException;

/** A wardrobe or shop action the rules refuse; `reason` is the `api.cosmetic.*` message key. */
final class CosmeticRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status = 409)
    {
        parent::__construct($reason);
    }

    public function playerMessage(): string
    {
        return match ($this->reason) {
            'not_for_sale' => __('api.cosmetic.not_for_sale'),
            'already_owned' => __('api.cosmetic.already_owned'),
            'insufficient' => __('api.cosmetic.insufficient'),
            'offer_used' => __('api.cosmetic.offer_used'),
            'price_changed' => __('api.cosmetic.price_changed'),
            'shop_locked' => __('api.cosmetic.shop_locked'),
            'not_undoable' => __('api.cosmetic.not_undoable'),
            'not_owned' => __('api.cosmetic.not_owned'),
            'wrong_slot' => __('api.cosmetic.wrong_slot'),
            default => __('api.cosmetic.unknown_slot'),
        };
    }
}
