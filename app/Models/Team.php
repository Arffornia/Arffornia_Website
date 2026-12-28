<?php

namespace App\Models;

use App\Casts\MillisecondTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property int $progression_id
 * @property int|null $founder_id
 * @property Carbon|null $founder_left_at when the game saw the founder leave, null while they are in the team or when it is not known
 * @property int|null $founder_progression_id the founder's own progression when they left, which a team they founded next started from
 * @property Carbon|null $others_left_at the latest departure the game saw among the others
 * @property-read User|null $founder
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, User> $members
 * @property-read int|null $members_count
 * @property-read Progression $progression
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team whereProgressionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team withTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Team withoutTrashed()
 *
 * @mixin \Eloquent
 */
class Team extends Model
{
    use HasFactory, SoftDeletes;

    public $incrementing = false; // Using FTB Teams uuid

    protected $keyType = 'string';

    protected $fillable = ['id', 'name', 'progression_id', 'founder_id', 'founder_left_at', 'founder_progression_id', 'others_left_at'];

    protected $casts = ['founder_left_at' => MillisecondTime::class, 'others_left_at' => MillisecondTime::class];

    public function progression()
    {
        return $this->belongsTo(Progression::class);
    }

    /** @return BelongsTo<User, $this> */
    public function founder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'founder_id');
    }

    /** @return HasMany<User, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
