<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A real-money purchase through Stripe Checkout (spec 027).
 *
 * @property int $id
 * @property int|null $user_id null once the buyer's account is deleted
 * @property-read User|null $user
 * @property string $product
 * @property string|null $stripe_checkout_session_id
 * @property string|null $stripe_payment_intent_id
 * @property int $amount_cents
 * @property string $currency
 * @property int $arffs
 * @property string $status
 * @property int $amount_refunded_cents
 * @property Carbon|null $withdrawal_waiver_at
 * @property bool $tos_accepted
 * @property int|null $pending_reward_id
 * @property Carbon|null $fulfilled_at
 * @property Carbon|null $refunded_at
 * @property Carbon|null $disputed_at
 * @property string|null $closed_dispute_id
 * @property Carbon $created_at
 */
class Payment extends Model
{
    use HasFactory;

    public const STATUS_CREATED = 'created';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_DISPUTED = 'disputed';

    /** Paid on Stripe but not delivered: the Session did not match the payment row. An admin decides. */
    public const STATUS_REVIEW = 'review';

    protected $guarded = ['id'];

    protected $casts = [
        'amount_cents' => 'integer',
        'arffs' => 'integer',
        'amount_refunded_cents' => 'integer',
        'tos_accepted' => 'boolean',
        'withdrawal_waiver_at' => 'datetime',
        'fulfilled_at' => 'datetime',
        'refunded_at' => 'datetime',
        'disputed_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Ledger `ref` of every Arffs change tied to this payment after the purchase (refund, dispute). */
    public function ledgerRef(): string
    {
        return "payment:{$this->id}";
    }
}
