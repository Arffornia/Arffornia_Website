<?php

namespace App\Http\Controllers;

use App\Http\Resources\PlayerGraphResource;
use App\Models\User;
use App\Progression\ProgressionVisibility;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class PlayerGraphController extends Controller
{
    public function __construct(private UserService $userService) {}

    /** The whole tree with the player's progress, read by the mod to name the player's target. */
    public function show(string $playerUuid): PlayerGraphResource
    {
        $progression = $this->player($playerUuid)->activeProgression;
        abort_unless(app(ProgressionVisibility::class)->canSee($progression), 404, __('api.user.not_found'));

        return new PlayerGraphResource($progression);
    }

    /** Old links to a player's tree (the page before the progression viewer). */
    public function redirect(string $playerUuid): RedirectResponse
    {
        return redirect()->route('progression.player', ['playerName' => $this->player($playerUuid)->name], Response::HTTP_FOUND);
    }

    private function player(string $playerUuid): User
    {
        $user = $this->userService->getUserByUuid($playerUuid);
        abort_if($user === null, 404, __('api.user.not_found'));

        return $user;
    }
}
