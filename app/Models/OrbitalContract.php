<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One weekly contract of spec 033. Counts are in crates: a crate is `target` events that match
 * `criteria`, by one player. The hold is what was delivered and not lifted yet.
 *
 * @property int $id
 * @property string $key
 * @property string $status
 * @property int|null $live
 * @property array<string, mixed> $criteria
 * @property int $target
 * @property string $icon
 * @property array{en: string, fr: string} $task
 * @property array{en: string, fr: string} $name
 * @property array{en: string, fr: string} $brief
 * @property list<array<string, mixed>> $reward
 * @property int $path_xp
 * @property int $active_players
 * @property int $goal
 * @property int $delivered
 * @property int $lifted
 * @property Carbon|null $opened_at
 * @property Carbon|null $last_lift_on
 * @property Carbon|null $completed_at
 * @property Carbon|null $closed_at
 * @property int|null $created_by
 * @property-read int|null $players_count
 */
class OrbitalContract extends Model
{
    /** Chosen by an admin, opens next. */
    public const STATUS_PLANNED = 'planned';

    public const STATUS_OPEN = 'open';

    /** Goal lifted; a first crate still earns the reward until the next contract opens. */
    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CLOSED = 'closed';

    protected $guarded = [];

    protected $casts = [
        'name' => 'array',
        'brief' => 'array',
        'reward' => 'array',
        'criteria' => 'array',
        'target' => 'integer',
        'task' => 'array',
        'path_xp' => 'integer',
        'active_players' => 'integer',
        'goal' => 'integer',
        'delivered' => 'integer',
        'lifted' => 'integer',
        'opened_at' => 'datetime',
        'last_lift_on' => 'date:Y-m-d',
        'completed_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    /** A text column in the request's locale. */
    public function text(string $column): string
    {
        $text = $this->getAttribute($column);

        return $text[app()->getLocale()] ?? $text['en'];
    }

    public function hold(): int
    {
        return max(0, $this->delivered - $this->lifted);
    }

    public function isCovered(): bool
    {
        return $this->delivered >= $this->goal;
    }
}
