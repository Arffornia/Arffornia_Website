<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\TeamRepository;
use App\Repositories\UserRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TeamService
{
    protected TeamRepository $teamRepository;

    protected UserRepository $userRepository;

    public function __construct(TeamRepository $teamRepository, UserRepository $userRepository)
    {
        $this->teamRepository = $teamRepository;
        $this->userRepository = $userRepository;
    }

    /**
     * Sets a player's team to what the game server observed at $observedAt. Idempotent: replaying
     * the call, or receiving an older observation after a newer one, leaves the state unchanged.
     * A team seen for the first time takes over the progression of its owner, by default the player.
     * Returns false only when the player does not exist.
     */
    public function syncPlayerTeam(string $playerUuid, ?string $teamUuid, ?string $teamName, CarbonInterface $observedAt, ?string $ownerUuid = null): bool
    {
        return DB::transaction(function () use ($playerUuid, $teamUuid, $teamName, $observedAt, $ownerUuid) {
            $user = User::where('uuid', $playerUuid)->lockForUpdate()->first();
            if (! $user) {
                Log::error('TeamService: User not found for UUID '.$playerUuid);

                return false;
            }

            if ($user->team_synced_at !== null && $observedAt->lessThanOrEqualTo($user->team_synced_at)) {
                return true;
            }

            // The old team first: a founder who leaves it empty brings its progression into the new one.
            if ($user->team_id !== null && $user->team_id !== $teamUuid) {
                $previousTeamId = $user->team_id;
                $user->team_id = null;
                $user->active_progression_id = $user->solo_progression_id;
                $user->save();
                $this->closeIfEmpty($previousTeamId, $user);
            }

            if ($teamUuid === null) {
                $user->active_progression_id = $user->solo_progression_id;
            } else {
                $owner = $ownerUuid === null || $ownerUuid === $playerUuid ? null : User::where('uuid', $ownerUuid)->lockForUpdate()->first();
                $team = $this->teamRepository->findOrCreateTeam($teamUuid, $teamName ?? $teamUuid, $owner ?? $user);
                $user->team_id = $team->id;
                $user->active_progression_id = $team->progression_id;
            }

            $user->team_synced_at = $observedAt;
            $user->save();

            return true;
        });
    }

    public function handlePlayerJoin(string $playerUuid, string $teamUuid, string $teamName): bool
    {
        return $this->syncPlayerTeam($playerUuid, $teamUuid, $teamName, now());
    }

    public function handlePlayerLeave(string $playerUuid): bool
    {
        return $this->syncPlayerTeam($playerUuid, null, null, now());
    }

    private function closeIfEmpty(string $teamId, User $lastMember): void
    {
        if (User::where('team_id', $teamId)->exists()) {
            return;
        }

        $team = $this->teamRepository->findByUuid($teamId);
        if ($team !== null && $team->founder_id === $lastMember->id) {
            $this->teamRepository->giveBackToFounder($team, $lastMember);
            Log::info('Team '.$teamId.' is empty: its progression went back to its founder.');

            return;
        }

        $this->teamRepository->softDelete($teamId);
        Log::info('Team '.$teamId.' has been soft-deleted as it is now empty.');
    }

    /**
     * Handles disbanding a team.
     */
    public function handleTeamDisband(string $teamUuid): bool
    {
        $team = $this->teamRepository->findByUuid($teamUuid);
        if (! $team) {
            return false;
        }

        // Reassign all members to their solo progression
        User::where('team_id', $team->id)->chunkById(100, function ($members) {
            foreach ($members as $member) {
                $member->team_id = null;
                $member->active_progression_id = $member->solo_progression_id;
                $member->save();
            }
        });

        // Soft delete the team
        return $this->teamRepository->softDelete($team->id);
    }
}
