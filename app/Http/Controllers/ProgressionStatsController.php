<?php

namespace App\Http\Controllers;

use App\Models\Progression;
use App\Models\User;
use App\Progression\PlayerStatsService;
use App\Progression\ProgressionStatsService;
use App\Progression\ProgressionVisibility;
use App\Services\UserService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** Spec 019 statistics: the admin page, the player page and the player stats route. */
class ProgressionStatsController extends Controller
{
    public function __construct(
        private readonly ProgressionStatsService $adminStats,
        private readonly PlayerStatsService $playerStats,
        private readonly ProgressionVisibility $visibility,
        private readonly UserService $users,
    ) {
    }

    public function adminView(): View
    {
        return view('admin.progression_stats', ['stats' => $this->adminStats->stats()]);
    }

    /** A private progression answers 404, as a missing one. */
    public function playerView(string $playerName): View
    {
        $player = $this->users->getUserByName($playerName);
        $progression = $player?->activeProgression;
        abort_if($progression === null || !$this->visibility->canSee($progression), 404);

        return view('pages.progression_stats', [
            'player' => $player,
            'stats' => $this->playerStats->stats($progression),
            ...$this->profileChrome($player, $progression),
        ]);
    }

    /** Same visibility as the stats page: a private team is 404 to anyone outside it but admins. */
    public function teamView(string $playerName): View
    {
        $player = $this->users->getUserByName($playerName);
        $progression = $player?->activeProgression;
        abort_if($progression === null || !$this->visibility->canSee($progression), 404);

        return view('pages.progression_team', [
            'player' => $player,
            'team' => $this->playerStats->team($progression),
            ...$this->profileChrome($player, $progression),
        ]);
    }

    /**
     * What the profile banner and tabs need: the members' UUIDs for their skins, and whether this visitor gets the
     * settings tab (the player, or whoever may flip the progression's privacy).
     *
     * @return array{uuids: array<string, string>, settings: bool}
     */
    private function profileChrome(User $player, Progression $progression): array
    {
        $viewer = auth()->user();

        return [
            'uuids' => User::where('active_progression_id', $progression->id)->pluck('uuid', 'name')->all(),
            'settings' => $viewer !== null && ($viewer->id === $player->id || ProgressionVisibility::switchFor($player, $viewer) !== null),
        ];
    }

    public function show(string $progression): JsonResponse
    {
        $found = Progression::find($progression);
        if ($found === null || !$this->visibility->canSee($found)) {
            return response()->json(['message' => __('api.progression.not_found')], Response::HTTP_NOT_FOUND);
        }
        $stats = $this->playerStats->stats($found);

        return $stats === null
            ? response()->json(['message' => __('api.progression.no_model')], Response::HTTP_NOT_FOUND)
            : response()->json($stats);
    }
}
