<?php

namespace App\Models;

use App\Rewards\RewardEffects;
use App\Rewards\RewardGrants;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $shop_item_id
 * @property array<array-key, mixed>|null $commands
 * @property list<array<string, mixed>>|null $contents
 * @property string $status
 * @property string $source
 * @property string|null $claim_key
 * @property Carbon|null $claimed_at
 * @property string|null $hold_reason
 * @property bool $announce
 * @property array{en: string, fr: string}|null $label
 * @property string|null $grant_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PendingReward newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PendingReward newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PendingReward query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PendingReward whereCommands($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PendingReward whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PendingReward whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PendingReward whereShopItemId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PendingReward whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PendingReward whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PendingReward whereUserId($value)
 *
 * @mixin \Eloquent
 */
class PendingReward extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_CLAIMED = 'claimed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_ON_HOLD = 'on_hold';

    public const SOURCE_SHOP = 'shop';

    public const SOURCE_VOTE = 'vote';

    public const SOURCE_STREAK = 'streak';

    public const SOURCE_PATH_LEVEL = 'path_level';

    public const SOURCE_TUTORIAL = 'tutorial';

    public const SOURCE_EVENT = 'event';

    public const SOURCE_SUPPORTER = 'supporter';

    public const SOURCE_PURCHASE = 'purchase';

    public const SOURCE_KIT = 'kit';

    public const SOURCE_STAGE = 'stage';

    public const SOURCE_ADMIN = 'admin';

    public const SOURCE_CONTRACT = 'contract';

    /**
     * `commands` is the legacy console-command form, still written while game servers run a mod version that
     * reads it over JDBC. Delivery uses `contents`.
     */
    protected $fillable = [
        'user_id',
        'shop_item_id',
        'commands',
        'contents',
        'status',
        'source',
        'claim_key',
        'claimed_at',
        'hold_reason',
        'announce',
        'label',
        'grant_key',
    ];

    protected $casts = [
        'commands' => 'array',
        'contents' => 'array',
        'announce' => 'boolean',
        'label' => 'array',
        'claimed_at' => 'datetime',
    ];

    /**
     * Entries the website applies itself (Arffs, cosmetics) take effect when the row is created, whoever creates it,
     * so the mod only shows them. Callers create rewards inside a transaction; {@see RewardGrants}
     * does it for new code.
     */
    protected static function booted(): void
    {
        static::created(fn (PendingReward $reward) => app(RewardEffects::class)->apply($reward));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
