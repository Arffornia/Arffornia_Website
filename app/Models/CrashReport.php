<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
 * @property \Illuminate\Support\Carbon|null $notified_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User|null $user
 */
class CrashReport extends Model
{
    public const ENVIRONMENTS = ['production', 'staging', 'slot'];

    protected $fillable = [
        'user_id', 'environment', 'launcher_version', 'exit_code', 'comment',
        'first_exception', 'crash_report', 'latest_log',
    ];

    protected $casts = [
        'exit_code' => 'integer',
        'notified_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
