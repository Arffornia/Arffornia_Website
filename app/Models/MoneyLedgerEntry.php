<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One change of a player's Arffs. Append-only: rows are never updated or deleted, a correction is a new row.
 *
 * @property int $id
 * @property int $user_id
 * @property int $delta
 * @property string $reason
 * @property string|null $ref
 * @property string $idempotency_key
 * @property int|null $actor_id
 * @property string|null $note
 * @property Carbon $created_at
 */
class MoneyLedgerEntry extends Model
{
    protected $table = 'money_ledger';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = [
        'delta' => 'integer',
        'created_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
