<?php

namespace App\Economy;

use App\Models\MoneyLedgerEntry;

/** The ledger row a call wrote, or the one an earlier call with the same idempotency key wrote (`replayed`). */
final class LedgerResult
{
    public function __construct(
        public readonly MoneyLedgerEntry $entry,
        public readonly bool $replayed,
        public readonly int $balance,
    ) {}
}
