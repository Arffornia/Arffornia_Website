<?php

namespace App\Http\Controllers;

use App\Content\PackVisibility;
use App\Economy\PlayerAccess;
use App\Models\PathQuest;
use App\Models\User;
use App\Paths\PathCatalogue;
use App\Paths\PathProgress;
use App\Paths\PathRefused;
use App\Paths\QuestCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Player paths (spec 027 Endpoints). */
class PathController extends Controller
{
    public function __construct(
        private readonly PathCatalogue $catalogue,
        private readonly PathProgress $progress,
        private readonly QuestCatalogue $quests,
        private readonly PackVisibility $visibility,
    ) {}

    /** Public: the paths, their levels and what each level gives. */
    public function index(): JsonResponse
    {
        $thresholds = config('paths.levels');

        return response()->json([
            'switch_cooldown_hours' => (int) config('paths.switch_cooldown_hours'),
            'paths' => collect($this->catalogue->paths())->map(fn (array $path) => [
                'key' => $path['key'],
                'theme' => $path['theme'],
                'name' => $path['name'],
                'levels' => collect($path['levels'])->map(fn (array $level) => [
                    'level' => $level['level'],
                    'xp' => (int) $thresholds[$level['level']],
                    'name' => $level['name'],
                    'contents' => $this->catalogue->levelContents($path['key'], $level['level']),
                ])->values(),
            ])->values(),
        ]);
    }

    /** Game server: the published quests, cached on disk by the mod; `since` equal to the version answers `unchanged`. */
    public function quests(Request $request): JsonResponse
    {
        $version = $this->quests->version();
        if ($request->query('since') === $version) {
            return response()->json(['version' => $version, 'unchanged' => true, 'quests' => []]);
        }

        return response()->json([
            'version' => $version,
            'unchanged' => false,
            'quests' => PathQuest::where('status', PathQuest::STATUS_PUBLISHED)->orderBy('path')->orderBy('id')->get()
                ->filter(fn (PathQuest $q) => $this->visibility->showsQuest($q))
                ->map(fn (PathQuest $q) => [
                    'key' => $q->key,
                    'path' => $q->path,
                    'band' => $q->band,
                    'xp' => $q->xp,
                    'arffs' => $q->arffs,
                    'version' => $q->version,
                ] + $q->forPack())->values(),
        ]);
    }

    /**
     * Active path, XP and level per path. Public for players who appear in rankings; the others are answered as unknown,
     * except to the game server, themselves and admins, who send their token.
     */
    public function show(Request $request, string $playerUuid): JsonResponse
    {
        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null || (! $player->show_in_rankings && ! PlayerAccess::canRead($request->user('sanctum'), $player))) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }

        return response()->json(Arr::except($this->progress->state($player), ['banked_xp', 'switched_at']));
    }

    /** Game server or owner: pick or switch; `409` with `retry_after` (seconds) during the cooldown. */
    public function choose(Request $request, string $playerUuid): JsonResponse
    {
        $data = $request->validate(['path' => ['required', 'string', Rule::in($this->catalogue->keys())]]);
        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }
        $caller = $request->user();
        if (! PlayerAccess::isGameServer($caller) && ! PlayerAccess::isOwner($caller, $player)) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }

        try {
            $this->progress->choose($player, $data['path']);
        } catch (PathRefused $e) {
            return $this->refused($e);
        }

        return response()->json($this->progress->state($player));
    }

    /** Game server only: a quest of the active path is done. The key only makes retries safe; a quest counts once. */
    public function xp(Request $request, string $playerUuid): JsonResponse
    {
        if (! PlayerAccess::isGameServer($request->user())) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }
        $data = $request->validate([
            'path' => ['required', 'string', Rule::in($this->catalogue->keys())],
            'quest' => ['required', 'string', 'max:128'],
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_:.-]{8,100}$/'],
        ]);
        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }
        $quest = PathQuest::where('key', $data['quest'])->first();
        $replay = $quest !== null && DB::table('path_xp_events')->where('idempotency_key', "quest:{$player->id}:{$quest->key}")->exists();
        if ($quest !== null && $quest->path !== $data['path'] && ! $replay) {
            return $this->refused(new PathRefused('unknown_quest', 404));
        }

        try {
            $result = $this->progress->completeQuest($player, $data['quest']);
        } catch (PathRefused $e) {
            return $this->refused($e);
        }

        return response()->json($result + $this->progress->state($player));
    }

    /** Game server only: the tour is done (kit, and 100 XP to the active path or banked for the first pick). */
    public function tutorial(Request $request, string $playerUuid): JsonResponse
    {
        if (! PlayerAccess::isGameServer($request->user())) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }
        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }

        $reward = $this->progress->tutorialCompleted($player);

        return response()->json(['reward_id' => $reward->id] + $this->progress->state($player));
    }

    /** Admin (signed in) or event XP grant with a reason. */
    public function adminXp(Request $request, string $playerUuid): JsonResponse
    {
        $admin = $request->user();
        if (! $admin instanceof User) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }
        $data = $request->validate([
            'path' => ['required', 'string', Rule::in($this->catalogue->keys())],
            'amount' => ['required', 'integer', 'min:1', 'max:'.(int) config('paths.admin_xp_max')],
            'source' => ['required', Rule::in([PathProgress::SOURCE_ADMIN, PathProgress::SOURCE_EVENT])],
            'note' => ['required', 'string', 'min:3', 'max:180'],
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_:.-]{8,100}$/'],
        ]);
        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }

        try {
            $granted = $this->progress->grantXp($player, $data['path'], (int) $data['amount'], $data['source'],
                "admin_xp:{$player->uuid}:{$data['idempotency_key']}", $data['note'], $admin->id);
        } catch (PathRefused $e) {
            return $this->refused($e);
        }

        return response()->json(['replayed' => ! $granted] + $this->progress->state($player));
    }

    private function refused(PathRefused $e): JsonResponse
    {
        $message = match ($e->reason) {
            'cooldown' => __('api.path.cooldown'),
            'not_active' => __('api.path.not_active'),
            'unknown_quest' => __('api.path.unknown_quest'),
            'not_started' => __('api.path.not_started'),
            'key_reused' => __('api.wallet.key_reused'),
            default => __('api.path.unknown_path'),
        };
        $body = ['message' => $message, 'code' => $e->reason];
        if ($e->retryAfter !== null) {
            $body['retry_after'] = $e->retryAfter;
        }

        return response()->json($body, $e->status, $e->retryAfter !== null ? ['Retry-After' => (string) $e->retryAfter] : []);
    }
}
