<?php

namespace App\Http\Controllers;

use App\Achievements\BadgeService;
use App\Models\User;
use App\Services\HomeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Public badge pages and API (spec 024): catalogue, badge page, scoreboard, a player's wall and showcase. */
class BadgeController extends Controller
{
    public function __construct(private readonly BadgeService $badges)
    {
    }

    public function catalogueView(): View
    {
        return view('pages.badges.index', ['categories' => $this->badges->catalogue()]);
    }

    public function badgeView(string $id): View
    {
        $page = $this->badges->page($id, auth()->user());
        abort_if($page === null, Response::HTTP_NOT_FOUND);

        return view('pages.badges.show', ['page' => $page]);
    }

    public function scoreboardView(): View
    {
        $rows = $this->badges->scoreboard((int) config('achievements.scoreboard_page'));

        return view('pages.badges.scoreboard', [
            'rows' => $rows,
            'showcases' => $rows->mapWithKeys(fn (array $row) => [$row['user']->id => $this->badges->showcase($row['user'])])->all(),
        ]);
    }

    public function catalogueJson(): JsonResponse
    {
        return response()->json(['categories' => $this->badges->catalogue()]);
    }

    public function badgeJson(string $id): JsonResponse
    {
        $page = $this->badges->page($id, self::player(auth('sanctum')->user()));
        if ($page === null) {
            return response()->json(['message' => __('api.achievement.not_found')], Response::HTTP_NOT_FOUND);
        }
        $player = fn (?array $p) => $p === null ? null : [...$p, 'unlocked_at' => $p['unlocked_at']->toIso8601String()];

        return response()->json([...$page, 'first' => $player($page['first']), 'recent' => array_map($player, $page['recent'])]);
    }

    public function scoreboardJson(Request $request): JsonResponse
    {
        $limit = (int) ($request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:100']])['limit'] ?? 10);

        return response()->json(['scoreboard' => $this->badges->scoreboard($limit)->map(fn (array $row) => [
            'rank' => $row['rank'], 'name' => $row['user']->name, 'uuid' => $row['user']->uuid, 'team' => $row['user']->team?->name, 'score' => $row['score'],
        ])->values()]);
    }

    public function playerBadgesJson(string $playerUuid): JsonResponse
    {
        $user = User::where('uuid', $playerUuid)->first();
        if ($user === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }
        $wall = $this->badges->wall($user, self::player(auth('sanctum')->user()));
        if ($wall['private']) {
            return response()->json(['message' => __('api.achievement.private')], Response::HTTP_FORBIDDEN);
        }

        return response()->json($wall);
    }

    /** The showcase picker of the profile, for the signed-in player. An empty list goes back to the rarest three. */
    public function updateShowcase(Request $request): JsonResponse
    {
        $user = self::player($request->user());
        abort_if($user === null, Response::HTTP_FORBIDDEN);
        $ids = $request->validate(['ids' => ['present', 'array', 'list', 'max:' . config('achievements.showcase_size')], 'ids.*' => ['string', 'max:96']])['ids'];
        $saved = $this->badges->setShowcase($user, $ids);
        Cache::forget(HomeService::RANKINGS_CACHE_KEY);

        return response()->json(['ids' => $saved]);
    }

    /** "Show my badges" switch of the profile (D5). */
    public function updateVisibility(Request $request): JsonResponse
    {
        $wanted = (bool) $request->validate(['public' => ['required', 'boolean']])['public'];
        $request->user()->forceFill(['show_badges' => $wanted])->save();
        Cache::forget(HomeService::RANKINGS_CACHE_KEY);

        return response()->json(['public' => $wanted]);
    }

    /** Service tokens (the game server) are not players: they see what a visitor sees. */
    private static function player(mixed $viewer): ?User
    {
        return $viewer instanceof User ? $viewer : null;
    }
}
