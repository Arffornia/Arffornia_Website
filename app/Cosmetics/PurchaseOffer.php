<?php

namespace App\Cosmetics;

/**
 * What the confirmation page showed: the price, and which purchase of this item by this player it would be. Sent back
 * with the order, so an old or repeated one never starts a purchase the player did not confirm.
 */
final readonly class PurchaseOffer
{
    public function __construct(public int $price, public int $purchase) {}
}
