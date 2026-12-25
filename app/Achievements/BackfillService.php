<?php

namespace App\Achievements;

use App\Models\Progression;
use App\Models\User;
use App\Models\UserAchievement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Grants an achievement to players who already meet it, from data the website keeps (spec 024 Backfill): web
 * triggers from votes, streaks and account dates, `milestone_delivered` from the milestones each player completed
 * themselves (the safe side of D7: what their team did before they joined never counts). Badges only, no reward (D8),
 * and no notice per badge: the mod shows one summary toast.
 */
class BackfillService
{
    public const BACKFILLABLE = ['vote_cast', 'streak_reached', 'account_created_before', 'milestone_delivered'];

    public function __construct(private readonly UnlockService $unlocks) {}

    public static function supports(AchievementDocument $doc): bool
    {
        return in_array($doc->trigger(), self::BACKFILLABLE, true)
            && ($doc->criteria()['conditions'] ?? []) === []
            && $doc->window() === null;
    }

    /**
     * Who would get which level now, without the levels they already hold.
     *
     * @return list<array{user: User, level: int, at: CarbonImmutable}>
     */
    public function candidates(AchievementDocument $doc): array
    {
        if (! self::supports($doc)) {
            return [];
        }
        $held = UserAchievement::where('achievement_id', $doc->id())->get(['user_id', 'level'])
            ->map(fn ($row) => $row->user_id.':'.$row->level)->flip();
        $completions = $doc->trigger() === 'milestone_delivered' ? $this->completionDates() : [];
        $now = CarbonImmutable::now();

        $candidates = [];
        foreach (User::query()->orderBy('id')->cursor() as $user) {
            $dates = $completions[$user->uuid] ?? [];
            $value = $doc->trigger() === 'milestone_delivered' ? count($dates) : WebEvaluator::value($user, $doc);
            foreach ($doc->levels() as $level) {
                if ($value < $level['target'] || $held->has($user->id.':'.$level['level'])) {
                    continue;
                }
                $at = match ($doc->trigger()) {
                    'milestone_delivered' => CarbonImmutable::parse($dates[$level['target'] - 1]),
                    'account_created_before' => CarbonImmutable::parse($user->created_at),
                    default => $now,
                };
                $candidates[] = ['user' => $user, 'level' => $level['level'], 'at' => $at];
            }
        }

        return $candidates;
    }

    /** @return array{players: int, levels: int} */
    public function run(AchievementDocument $doc, string $actor): array
    {
        $candidates = $this->candidates($doc);
        $levels = 0;
        foreach ($candidates as $candidate) {
            $levels += $this->unlocks->grant($candidate['user'], $doc, $candidate['level'], UserAchievement::SOURCE_BACKFILL, $candidate['at']) === null ? 0 : 1;
        }
        AchievementAudit::log('backfill', $doc->id(), null, null, $actor, "{$levels} levels");

        return ['players' => count(array_unique(array_map(fn (array $c) => $c['user']->id, $candidates))), 'levels' => $levels];
    }

    /** @return array<string, list<string>> completion times by player UUID, oldest first */
    private function completionDates(): array
    {
        $dates = [];
        foreach (DB::table('progression_milestones')->whereNotIn('progression_id', Progression::unusedIds())->whereNotNull('completed_by')->orderBy('completed_at')->get(['completed_by', 'completed_at']) as $row) {
            $dates[$row->completed_by][] = (string) $row->completed_at;
        }

        return $dates;
    }
}
