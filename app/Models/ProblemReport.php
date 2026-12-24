<?php

namespace App\Models;

use App\Support\ReportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A problem a player reported from inside the game (docs/api/problem-reports.md). Its texts are untrusted.
 *
 * @property int $id
 * @property string $report_uuid
 * @property int|null $user_id
 * @property string $player_uuid
 * @property string $message
 * @property array<string, string|int> $context
 * @property string|null $error_lines
 * @property string|null $screenshot
 * @property ReportStatus $status
 * @property string|null $staff_reply
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 */
class ProblemReport extends Model
{
    protected $fillable = [
        'report_uuid', 'user_id', 'player_uuid', 'message', 'context', 'error_lines', 'screenshot',
    ];

    protected $attributes = ['status' => 'received'];

    protected $hidden = ['screenshot'];

    protected $casts = [
        'context' => 'array',
        'status' => ReportStatus::class,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
