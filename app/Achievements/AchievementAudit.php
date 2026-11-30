<?php

namespace App\Achievements;

use Illuminate\Support\Facades\DB;

/** The audit log of spec 024: catalogue changes, grants, revokes and pauses, newest first on the admin page. */
final class AchievementAudit
{
    public static function log(string $action, ?string $achievementId, ?int $level, ?int $userId, ?string $actor, ?string $reason = null): void
    {
        DB::table('achievement_audit')->insert([
            'action' => $action,
            'achievement_id' => $achievementId,
            'level' => $level,
            'user_id' => $userId,
            'actor' => $actor === null ? null : mb_substr($actor, 0, 64),
            'reason' => $reason === null ? null : mb_substr($reason, 0, 255),
            'created_at' => now(),
        ]);
    }
}
