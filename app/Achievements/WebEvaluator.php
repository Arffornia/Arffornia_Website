<?php

namespace App\Achievements;

use App\Models\User;
use App\Models\UserAchievement;
use Carbon\CarbonImmutable;

/**
 * Evaluates the triggers only the website sees (spec 024): votes, streaks, account age and staff roles. Called after a vote and
 * after the daily connection; the backfill uses the same values.
 */
class WebEvaluator
{
    public function __construct(
        private readonly AchievementCatalogue $catalogue,
        private readonly UnlockService $unlocks,
    ) {
    }

    /** Runs the evaluation and reports a failure instead of throwing: callers are votes and streaks, which must not fail. */
    public static function evaluateSafely(User $user, ?string $trigger = null): void
    {
        try {
            app(self::class)->evaluate($user, $trigger);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /** @return int levels granted */
    public function evaluate(User $user, ?string $trigger = null): int
    {
        $now = CarbonImmutable::now();
        $granted = 0;
        foreach ($this->catalogue->published() as $doc) {
            if ($doc->source() !== UserAchievement::SOURCE_WEB || ($trigger !== null && $doc->trigger() !== $trigger)) {
                continue;
            }
            $window = $doc->window();
            if ($window !== null && ($now->lt($window['from']) || $now->gt($window['until']))) {
                continue;
            }
            $value = self::value($user, $doc);
            if ($value === null) {
                continue;
            }
            foreach ($doc->levels() as $level) {
                if ($level['target'] <= $value) {
                    $granted += $this->unlocks->grant($user, $doc, $level['level'], UserAchievement::SOURCE_WEB, $now) === null ? 0 : 1;
                }
            }
        }

        return $granted;
    }

    /** The player's value for a web trigger, compared with the level targets; null for a game or admin trigger. */
    public static function value(User $user, AchievementDocument $doc): ?int
    {
        $criteria = $doc->criteria();

        return match ($doc->trigger()) {
            'vote_cast' => $user->votes()->count(),
            'streak_reached' => max((int) $user->best_streak, (int) $user->day_streak),
            'account_created_before' => $user->created_at !== null && isset($criteria['before'])
                && $user->created_at->lt(CarbonImmutable::parse($criteria['before'])) ? 1 : 0,
            'role_held' => $user->role !== null && $user->hasAnyRole((array) ($criteria['roles'] ?? [])) ? 1 : 0,
            default => null,
        };
    }
}
