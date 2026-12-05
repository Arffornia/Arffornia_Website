<?php

namespace App\Achievements;

use App\Models\PendingReward;
use App\Models\User;
use App\Models\UserAchievement;
use App\Rewards\RewardCatalog;
use App\Services\HomeService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Records unlocks (spec 024). One row per player, achievement and level, whatever the source; a level's rewards are
 * queued in the same transaction, never for a backfill (D8). A revoke keeps the row (and any delivered reward).
 */
class UnlockService
{
    public const SOURCE_ACHIEVEMENT = 'achievement';

    public function __construct(
        private readonly AchievementCatalogue $catalogue,
        private readonly ScoreService $scores,
    ) {}

    /**
     * Grants one level. Returns the new unlock, or null when the player already had it.
     */
    public function grant(User $user, AchievementDocument $doc, int $level, string $source, CarbonInterface $at, ?string $teamId = null, ?string $actor = null, ?string $reason = null, bool $toasted = false): ?UserAchievement
    {
        $entry = $doc->level($level);
        if ($entry === null) {
            return null;
        }

        $unlock = DB::transaction(function () use ($user, $doc, $entry, $source, $at, $teamId, $toasted) {
            $existing = UserAchievement::where(['user_id' => $user->id, 'achievement_id' => $doc->id(), 'level' => $entry['level']])->lockForUpdate()->first();
            // A revoke stands against automatic sources (votes, streaks, game re-sends): only an admin grants it back.
            if ($existing !== null && ($existing->revoked_at === null || $source !== UserAchievement::SOURCE_ADMIN)) {
                return null;
            }
            $attributes = ['unlocked_at' => $at, 'source' => $source, 'team_id' => $teamId, 'revoked_at' => null, 'revoke_reason' => null,
                'notified_at' => $toasted ? now() : null];
            $unlock = $existing ?? new UserAchievement(['user_id' => $user->id, 'achievement_id' => $doc->id(), 'level' => $entry['level']]);
            try {
                $unlock->fill($attributes)->save();
            } catch (UniqueConstraintViolationException) {
                return null;
            }

            if ($existing === null && $source !== UserAchievement::SOURCE_BACKFILL && $entry['rewards'] !== []) {
                PendingReward::create([
                    'user_id' => $user->id,
                    'contents' => RewardCatalog::validate($entry['rewards']),
                    'commands' => [],
                    'status' => PendingReward::STATUS_PENDING,
                    'source' => self::SOURCE_ACHIEVEMENT,
                    'label' => ['en' => $doc->name('en', $entry['level']), 'fr' => $doc->name('fr', $entry['level'])],
                ]);
            }
            $this->scores->refresh($user->id);

            return $unlock;
        });

        if ($unlock !== null && ($source === UserAchievement::SOURCE_ADMIN || $reason !== null)) {
            AchievementAudit::log('grant', $doc->id(), $level, $user->id, $actor, $reason);
        }
        if ($unlock !== null) {
            DB::afterCommit(fn () => Cache::forget(HomeService::RANKINGS_CACHE_KEY));
        }

        return $unlock;
    }

    /** Grants a level and every lower one the player misses, the order the game would have unlocked them in. */
    public function grantUpTo(User $user, AchievementDocument $doc, int $level, string $source, CarbonInterface $at, ?string $teamId = null, ?string $actor = null, ?string $reason = null): int
    {
        $granted = 0;
        foreach ($doc->levels() as $entry) {
            if ($entry['level'] > $level) {
                break;
            }
            $granted += $this->grant($user, $doc, $entry['level'], $source, $at, $teamId, $actor, $reason) === null ? 0 : 1;
        }

        return $granted;
    }

    public function revoke(User $user, string $achievementId, int $level, string $reason, string $actor): bool
    {
        $revoked = DB::transaction(function () use ($user, $achievementId, $level, $reason) {
            $count = UserAchievement::where(['user_id' => $user->id, 'achievement_id' => $achievementId])->where('level', '>=', $level)
                ->active()->update(['revoked_at' => now(), 'revoke_reason' => mb_substr($reason, 0, 255)]);
            if ($count > 0) {
                DB::table('user_badge_showcase')->where(['user_id' => $user->id, 'achievement_id' => $achievementId])->where('level', '>=', $level)->delete();
                $this->scores->refresh($user->id);
            }

            return $count > 0;
        });
        if ($revoked) {
            AchievementAudit::log('revoke', $achievementId, $level, $user->id, $actor, $reason);
            Cache::forget(HomeService::RANKINGS_CACHE_KEY);
        }

        return $revoked;
    }

    /**
     * Game unlocks from the mod's outbox, idempotent per player, achievement and level.
     *
     * @param  list<array{player_uuid: string, achievement_id: string, level: int, occurred_at: string, team_id?: string|null, toasted?: bool}>  $items
     * @return list<array{player_uuid: string, achievement_id: string, level: int, status: string, reason?: string}>
     */
    public function recordGameUnlocks(array $items): array
    {
        usort($items, fn (array $a, array $b) => [$a['player_uuid'], $a['achievement_id'], $a['level']] <=> [$b['player_uuid'], $b['achievement_id'], $b['level']]);
        $results = [];
        $users = User::whereIn('uuid', array_unique(array_column($items, 'player_uuid')))->get()->keyBy('uuid');

        foreach ($items as $item) {
            $result = ['player_uuid' => $item['player_uuid'], 'achievement_id' => $item['achievement_id'], 'level' => (int) $item['level']];
            $refusal = $this->refusal($users[$item['player_uuid']] ?? null, $item);
            if ($refusal !== null) {
                $results[] = [...$result, 'status' => $refusal === 'duplicate' ? 'duplicate' : 'refused', ...($refusal === 'duplicate' ? [] : ['reason' => $refusal])];

                continue;
            }
            $user = $users[$item['player_uuid']];
            $doc = $this->catalogue->document($item['achievement_id']);
            $at = CarbonImmutable::parse($item['occurred_at']);
            $teamId = $item['team_id'] ?? null;

            // The mod sends one item per team member it credits (D7: the members when it fired), with
            // `toasted: false` for those it could not show the toast to, so they get it from the notices.
            $unlock = $this->grant($user, $doc, (int) $item['level'], UserAchievement::SOURCE_GAME, $at, $teamId, toasted: $item['toasted'] ?? true);
            $results[] = [...$result, 'status' => $unlock === null ? 'duplicate' : 'recorded'];
        }

        return $results;
    }

    /** Why a game unlock is not recorded, `duplicate` when it already is, or null to record it. */
    private function refusal(?User $user, array $item): ?string
    {
        if ($user === null) {
            return 'unknown_player';
        }
        $doc = $this->catalogue->document($item['achievement_id']);
        if ($doc === null || ($doc->data['status'] ?? null) !== 'published') {
            $already = $doc !== null && UserAchievement::where(['user_id' => $user->id, 'achievement_id' => $item['achievement_id'], 'level' => $item['level']])->exists();

            return $already ? 'duplicate' : 'unknown_achievement';
        }
        if ($doc->source() !== UserAchievement::SOURCE_GAME) {
            return 'wrong_source';
        }
        if ($doc->level((int) $item['level']) === null) {
            return 'unknown_level';
        }
        if (UserAchievement::where(['user_id' => $user->id, 'achievement_id' => $doc->id(), 'level' => $item['level']])->active()->exists()) {
            return 'duplicate';
        }
        $at = CarbonImmutable::parse($item['occurred_at']);
        $window = $doc->window();
        if ($window !== null && ($at->lt($window['from']) || $at->gt($window['until']) || now()->gt($window['until']->addHours((int) config('achievements.window_grace_hours'))))) {
            return 'outside_window';
        }
        if ($item['level'] > 1 && ! UserAchievement::where(['user_id' => $user->id, 'achievement_id' => $doc->id(), 'level' => $item['level'] - 1])->active()->exists()) {
            return 'level_order';
        }
        if ($user->achievements_paused_at !== null) {
            return 'paused';
        }
        // By event time: an outbox backlog flushed after an outage carries old times and is not a burst.
        $recent = UserAchievement::where('user_id', $user->id)->where('source', UserAchievement::SOURCE_GAME)->where('unlocked_at', '>=', now()->subMinute())->count();
        if ($recent >= (int) config('achievements.burst_per_minute')) {
            $user->forceFill(['achievements_paused_at' => now()])->save();
            AchievementAudit::log('pause', null, null, $user->id, 'system', "more than {$recent} game unlocks in a minute");
            Log::warning("Achievements paused for {$user->name}: {$recent} game unlocks in the last minute");

            return 'paused';
        }

        return null;
    }

    /**
     * Unlocks the game has not toasted yet: web, admin and backfilled ones.
     *
     * @return Collection<int, UserAchievement>
     */
    public function notices(User $user)
    {
        return UserAchievement::where('user_id', $user->id)->active()->whereNull('notified_at')->orderBy('unlocked_at')->orderBy('id')->get();
    }

    /** @param list<int> $ids */
    public function acknowledge(User $user, array $ids): int
    {
        return UserAchievement::where('user_id', $user->id)->whereIn('id', $ids)->whereNull('notified_at')->update(['notified_at' => now()]);
    }

    /**
     * Event results (spec 024 Events): the participation badge for everyone listed, the winner badge for the podium.
     *
     * @param  list<string>  $participants  player names
     * @param  list<string>  $winners  player names
     * @return array{granted: int, unknown: list<string>}
     */
    public function eventResults(?AchievementDocument $participation, ?AchievementDocument $winner, array $participants, array $winners, string $actor, string $reason): array
    {
        $granted = 0;
        $unknown = [];
        foreach ([[$participation, [...$participants, ...$winners]], [$winner, $winners]] as [$doc, $names]) {
            if ($doc === null) {
                continue;
            }
            foreach (array_unique($names) as $name) {
                $user = User::where('name', $name)->first();
                if ($user === null) {
                    $unknown[] = $name;

                    continue;
                }
                $granted += $this->grantUpTo($user, $doc, count($doc->levels()), UserAchievement::SOURCE_ADMIN, now(), null, $actor, $reason);
            }
        }

        return ['granted' => $granted, 'unknown' => array_values(array_unique($unknown))];
    }
}
