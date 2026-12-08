<?php

namespace App\Payments;

use RuntimeException;

/** A checkout the rules refuse before any payment; `reason` is the `payments.refused.*` message key. */
final class PaymentRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
