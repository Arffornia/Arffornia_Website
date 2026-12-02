<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $achievement_id
 * @property int $level
 * @property \Illuminate\Support\Carbon $unlocked_at
 * @property string $source
 * @property string|null $team_id
 * @property \Illuminate\Support\Carbon|null $notified_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property string|null $revoke_reason
 */
class UserAchievement extends Model
{
    public const SOURCE_GAME = 'game';
    public const SOURCE_WEB = 'web';
    public const SOURCE_ADMIN = 'admin';
    public const SOURCE_BACKFILL = 'backfill';

    protected $fillable = ['user_id', 'achievement_id', 'level', 'unlocked_at', 'source', 'team_id', 'notified_at', 'revoked_at', 'revoke_reason'];

    protected $casts = [
        'unlocked_at' => 'datetime',
        'notified_at' => 'datetime',
        'revoked_at' => 'datetime',
        'level' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at');
    }
}
