<?php

namespace App\Economy;

use RuntimeException;

final class InsufficientArffs extends RuntimeException
{
    public function __construct(public readonly int $balance, public readonly int $needed)
    {
        parent::__construct("Balance {$balance} is below {$needed}.");
    }
}
