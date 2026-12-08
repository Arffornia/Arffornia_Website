<?php

namespace App\Paths;

use RuntimeException;

/** A path action the rules refuse; `reason` is the `api.path.*` message key. */
final class PathRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status = 409, public readonly ?int $retryAfter = null)
    {
        parent::__construct($reason);
    }
}
