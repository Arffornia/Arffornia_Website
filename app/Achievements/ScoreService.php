<?php

namespace App\Achievements;

use App\Models\UserAchievement;
use Illuminate\Support\Facades\DB;

/**
 * The achievement score (spec 024 D2): each active unlocked level adds the points of its tier. Revoked levels add
 * nothing; retired and backfilled ones count. Ties go to whoever reached the score first (`reached_at`).
 */
class ScoreService
{
    public function __construct(private readonly AchievementCatalogue $catalogue)
    {
    }

    public static function points(string $tier): int
    {
        return (int) config('achievements.points.' . $tier, 0);
    }

    public function refresh(int $userId): int
    {
        // Serialises concurrent grants for one player (a game batch and a vote), so neither misses the other's row.
        DB::table('users')->where('id', $userId)->lockForUpdate()->first();
        $score = 0;
        $reached = null;
        foreach (UserAchievement::where('user_id', $userId)->active()->orderBy('unlocked_at')->get() as $unlock) {
            $level = $this->catalogue->document($unlock->achievement_id)?->level($unlock->level);
            if ($level === null) {
                continue;
            }
            $score += self::points($level['tier']);
            $reached = $unlock->unlocked_at;
        }

        DB::table('user_achievement_scores')->updateOrInsert(['user_id' => $userId], ['score' => $score, 'reached_at' => $reached]);

        return $score;
    }

    public function of(int $userId): int
    {
        return (int) DB::table('user_achievement_scores')->where('user_id', $userId)->value('score');
    }
}
