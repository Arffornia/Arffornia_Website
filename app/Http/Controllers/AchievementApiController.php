<?php

namespace App\Http\Controllers;

use App\Achievements\AchievementCatalogue;
use App\Achievements\AchievementDocument;
use App\Achievements\RarityService;
use App\Achievements\ScoreService;
use App\Achievements\UnlockService;
use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Achievement routes of the game server (spec 024 API): the catalogue, unlocks and progress from the mod's outbox,
 * notices of web and admin unlocks, a player's record on join, and the in-game admin commands.
 */
class AchievementApiController extends Controller
{
    private const UUID = 'regex:/^[0-9a-f]{32}$/';

    private const ID = 'regex:/^[a-z0-9_.-]+:[a-z0-9_.-]+$/';

    public function __construct(
        private readonly AchievementCatalogue $catalogue,
        private readonly UnlockService $unlocks,
        private readonly RarityService $rarity,
        private readonly ScoreService $scores,
    ) {}

    /** The published and retired entries the pack can reach, with rarity per level; `?since=` the mod's version answers `unchanged`. */
    public function catalogue(Request $request): JsonResponse
    {
        $since = $request->validate(['since' => ['sometimes', 'integer', 'min:0']])['since'] ?? null;
        $version = $this->catalogue->servedVersion();
        if ($since !== null && (int) $since === $version) {
            return response()->json(['version' => $version, 'unchanged' => true, 'achievements' => []]);
        }

        return response()->json([
            'version' => $version,
            'unchanged' => false,
            'points' => config('achievements.points'),
            'achievements' => array_map(fn (AchievementDocument $doc) => [
                ...$doc->data,
                'rarity' => array_map(fn (array $level) => ['level' => $level['level'], 'share' => $this->rarity->share($doc->id(), $level['level'])], $doc->levels()),
            ], $this->catalogue->served()),
        ]);
    }

    public function unlocks(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'unlocks' => ['required', 'array', 'list', 'max:200'],
            'unlocks.*.player_uuid' => ['required', 'string', self::UUID],
            'unlocks.*.achievement_id' => ['required', 'string', 'max:96'],
            'unlocks.*.level' => ['required', 'integer', 'min:1', 'max:10'],
            'unlocks.*.occurred_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
            'unlocks.*.team_id' => ['nullable', 'string', 'max:64'],
            'unlocks.*.toasted' => ['sometimes', 'boolean'],
        ]);

        return response()->json(['results' => $this->unlocks->recordGameUnlocks($validated['unlocks'])]);
    }

    /** Counter values for the progress bars on the wall; the mod sends at most one per player and minute. */
    public function progress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'progress' => ['required', 'array', 'list', 'max:500'],
            'progress.*.player_uuid' => ['required', 'string', self::UUID],
            'progress.*.achievement_id' => ['required', 'string', 'max:96'],
            'progress.*.value' => ['required', 'integer', 'min:0'],
        ]);
        $users = User::whereIn('uuid', array_unique(array_column($validated['progress'], 'player_uuid')))->pluck('id', 'uuid');
        $updated = 0;
        foreach ($validated['progress'] as $entry) {
            $userId = $users[$entry['player_uuid']] ?? null;
            if ($userId === null || $this->catalogue->document($entry['achievement_id']) === null) {
                continue;
            }
            DB::table('achievement_progress')->updateOrInsert(
                ['user_id' => $userId, 'achievement_id' => $entry['achievement_id']],
                ['value' => $entry['value'], 'updated_at' => now()],
            );
            $updated++;
        }

        return response()->json(['updated' => $updated]);
    }

    /** Unlocks the game has not toasted: web, admin, team and backfilled ones. Backfilled ones get one summary toast. */
    public function notices(string $playerUuid): JsonResponse
    {
        $user = $this->player($playerUuid);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return response()->json([
            'notices' => $this->unlocks->notices($user)->map(fn (UserAchievement $unlock) => [
                'id' => $unlock->id,
                ...$this->unlockJson($unlock),
            ])->values(),
        ]);
    }

    public function acknowledge(Request $request, string $playerUuid): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'list', 'max:500'], 'ids.*' => ['integer']])['ids'];
        $user = $this->player($playerUuid);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return response()->json(['acknowledged' => $this->unlocks->acknowledge($user, $ids)]);
    }

    private function player(string $playerUuid): JsonResponse|User
    {
        $user = preg_match('/^[0-9a-f]{32}$/', $playerUuid) ? User::where('uuid', $playerUuid)->first() : null;

        return $user ?? response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
    }

    /** The player's record, which the mod copies into its attachment on join: unlocks, progress and score. */
    public function record(string $playerUuid): JsonResponse
    {
        $user = $this->player($playerUuid);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return response()->json([
            'player_uuid' => $user->uuid,
            'score' => $this->scores->of($user->id),
            'show_badges' => $user->show_badges,
            'paused' => $user->achievements_paused_at !== null,
            'unlocks' => UserAchievement::where('user_id', $user->id)->active()->orderBy('unlocked_at')->get()
                ->map(fn (UserAchievement $unlock) => $this->unlockJson($unlock))->values(),
            'progress' => DB::table('achievement_progress')->where('user_id', $user->id)->pluck('value', 'achievement_id'),
        ]);
    }

    /** `/achievements admin grant <player> <id> [level]` in game; the mod checks arffornia.achievements.admin. */
    public function grant(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'player_uuid' => ['required', 'string', self::UUID],
            'achievement_id' => ['required', 'string', self::ID],
            'level' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'actor' => ['required', 'string', 'max:48'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $user = $this->player($validated['player_uuid']);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $doc = $this->catalogue->document($validated['achievement_id']);
        if ($doc === null) {
            return response()->json(['message' => __('api.achievement.not_found')], Response::HTTP_NOT_FOUND);
        }
        $level = (int) ($validated['level'] ?? count($doc->levels()));
        $granted = $this->unlocks->grantUpTo($user, $doc, $level, UserAchievement::SOURCE_ADMIN, now(), null, 'game:'.$validated['actor'], $validated['reason']);

        return response()->json(['granted' => $granted]);
    }

    public function revoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'player_uuid' => ['required', 'string', self::UUID],
            'achievement_id' => ['required', 'string', self::ID],
            'level' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'actor' => ['required', 'string', 'max:48'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $user = $this->player($validated['player_uuid']);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return response()->json(['revoked' => $this->unlocks->revoke($user, $validated['achievement_id'], (int) ($validated['level'] ?? 1), $validated['reason'], 'game:'.$validated['actor'])]);
    }

    /** @return array<string, mixed> */
    private function unlockJson(UserAchievement $unlock): array
    {
        $doc = $this->catalogue->document($unlock->achievement_id);
        $level = $doc?->level($unlock->level);

        return [
            'achievement_id' => $unlock->achievement_id,
            'level' => $unlock->level,
            'source' => $unlock->source,
            'unlocked_at' => $unlock->unlocked_at->toIso8601String(),
            'tier' => $level['tier'] ?? null,
            'announce' => $level['announce'] ?? 'none',
            'name' => $doc === null ? null : ['en' => $doc->name('en', $unlock->level), 'fr' => $doc->name('fr', $unlock->level)],
        ];
    }
}
