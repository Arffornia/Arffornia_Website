<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Who owns which cosmetic. One row per player and key; a revoke keeps the row (`revoked_at`), a new grant clears it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $cosmetic_key
 * @property string $source
 * @property string|null $source_ref
 * @property Carbon $granted_at
 * @property Carbon|null $revoked_at
 * @property string|null $revoke_reason
 * @property int|null $price_paid
 * @property int $purchase_count number of the last purchase, from the ledger; not a count of this row's purchases
 * @property Carbon|null $undone_at
 * @property Carbon|null $first_equipped_at
 */
class CosmeticEntitlement extends Model
{
    public const SOURCE_SHOP = 'shop';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'granted_at' => 'datetime',
        'revoked_at' => 'datetime',
        'undone_at' => 'datetime',
        'first_equipped_at' => 'datetime',
        'price_paid' => 'integer',
        'purchase_count' => 'integer',
    ];

    /** @return BelongsTo<Cosmetic, $this> */
    public function cosmetic(): BelongsTo
    {
        return $this->belongsTo(Cosmetic::class, 'cosmetic_key', 'key');
    }
}
