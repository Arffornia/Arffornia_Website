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
}
