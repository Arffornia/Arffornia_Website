<?php

namespace App\Models;

use App\Support\ReportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A game crash sent by the launcher (Arffornia/docs#65).
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $environment
 * @property string|null $launcher_version
 * @property int|null $exit_code
 * @property string|null $comment
 * @property string|null $first_exception
 * @property string|null $crash_report
 * @property string|null $latest_log
 * @property bool $under_retention
 * @property Carbon|null $notified_at
 * @property ReportStatus $status
 * @property string|null $staff_reply
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 */
class CrashReport extends Model
{
    public const ENVIRONMENTS = ['production', 'staging', 'slot'];

    protected $fillable = [
        'user_id', 'environment', 'launcher_version', 'exit_code', 'comment',
        'first_exception', 'crash_report', 'latest_log', 'under_retention',
    ];

    protected $attributes = ['status' => 'received'];

    protected $casts = [
        'exit_code' => 'integer',
        'notified_at' => 'datetime',
        'under_retention' => 'boolean',
        'status' => ReportStatus::class,
    ];

    /**
     * The reports the website may delete by itself: all of them, unless the older ones are kept by configuration.
     *
     * @return Builder<self>
     */
    public static function deletable(): Builder
    {
        return self::query()->when(! config('crash_reports.prune_older_rows'), fn (Builder $query) => $query->where('under_retention', true));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
