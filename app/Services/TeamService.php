<?php

namespace App\Services;

use App\Models\Team;
use App\Models\User;
use App\Repositories\TeamRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TeamService
{
    // Other code locks a player or a progression on its own: a deadlock with it is replayed, not answered with an error.
    private const ATTEMPTS = 3;

    public function __construct(private readonly TeamRepository $teamRepository) {}

    /**
     * Sets a player's team to what the game server observed at $observedAt. Idempotent: replaying
     * the call, or receiving an older observation after a newer one, leaves the state unchanged.
     * A team seen for the first time takes over the progression of its owner, by default the player.
     * Returns false only when the player does not exist.
     */
    public function syncPlayerTeam(string $playerUuid, ?string $teamUuid, ?string $teamName, CarbonInterface $observedAt, ?string $ownerUuid = null): bool
    {
        return DB::transaction(function () use ($playerUuid, $teamUuid, $teamName, $observedAt, $ownerUuid) {
            $this->teamRepository->lockTeamChanges();
            $user = User::where('uuid', $playerUuid)->first();
            if (! $user) {
                Log::error('TeamService: User not found for UUID '.$playerUuid);

                return false;
            }
            if ($user->team_synced_at !== null && $observedAt->lessThanOrEqualTo($user->team_synced_at)) {
                return true;
            }

            $owner = $teamUuid === null || $ownerUuid === null || $ownerUuid === $playerUuid ? null : User::where('uuid', $ownerUuid)->first();
            $this->teamRepository->lockPlayersAround(
                array_values(array_filter([$user->id, $owner?->id])),
                array_values(array_filter([$user->team_id, $owner?->team_id, $teamUuid])),
            );

            if ($teamUuid === null) {
                $this->takeOut($user, null, $observedAt);
            } else {
                $this->putIn($user, $teamUuid, $teamName ?? $teamUuid, $observedAt, $owner);
            }

            return true;
        }, self::ATTEMPTS);
    }

    public function handlePlayerJoin(string $playerUuid, string $teamUuid, string $teamName): bool
    {
        return $this->syncPlayerTeam($playerUuid, $teamUuid, $teamName, now());
    }

    public function handlePlayerLeave(string $playerUuid): bool
    {
        return $this->syncPlayerTeam($playerUuid, null, null, now());
    }

    /**
     * Takes a player out before their account is deleted. A team they founded passes to a member who stays: without a
     * founder, its progression would go to nobody when the last member leaves.
     */
    public function leaveForGood(User $user): void
    {
        DB::transaction(function () use ($user) {
            $this->teamRepository->lockTeamChanges();
            $founded = Team::where('founder_id', $user->id)->pluck('id')->all();
            $this->teamRepository->lockPlayersAround([$user->id], array_values(array_filter([$user->team_id, ...$founded])));

            foreach (Team::whereKey($founded)->get() as $team) {
                $heir = $this->teamRepository->heirOf($team);
                if ($heir !== null) {
                    $team->update(['founder_id' => $heir->id, 'founder_left_at' => null, 'founder_progression_id' => null]);
                }
            }
            $this->takeOut($user, null, now());
        }, self::ATTEMPTS);
    }

    /** The old team is left first: a founder who leaves it empty brings its progression into the new one. */
    private function putIn(User $user, string $teamUuid, string $teamName, CarbonInterface $observedAt, ?User $owner): void
    {
        $this->takeOut($user, $teamUuid, $observedAt);

        $team = $this->teamRepository->reopen($teamUuid);
        if ($team === null && $owner !== null && ($owner->team_synced_at === null || $owner->team_synced_at->lessThanOrEqualTo($observedAt))) {
            // Seeing them own this team is seeing them in it, whatever team they were in before.
            $this->putIn($owner, $teamUuid, $teamName, $observedAt, null);
            $team = $this->teamRepository->findByUuid($teamUuid);
        }
        $user->refresh();
        $team ??= $this->teamRepository->create($teamUuid, $teamName, $user);
        if ($team->founder_id === $user->id) {
            $team->update(['founder_left_at' => null, 'founder_progression_id' => null]);
        }

        $user->forceFill(['team_id' => $team->id, 'active_progression_id' => $team->progression_id, 'team_synced_at' => $observedAt])->save();
    }

    /** Puts the player back on their own progression, unless they are in $exceptTeam already. */
    private function takeOut(User $user, ?string $exceptTeam, CarbonInterface $observedAt): void
    {
        // Closing a team moves its founder, who may be this player.
        $user->refresh();
        if ($user->team_id !== null && $user->team_id === $exceptTeam) {
            return;
        }

        $team = $user->team_id === null ? null : $this->teamRepository->findByUuid($user->team_id);
        $user->forceFill(['team_id' => null, 'active_progression_id' => $user->solo_progression_id, 'team_synced_at' => $observedAt])->save();
        if ($team !== null) {
            $this->recordDeparture($team, $user, $observedAt);
            $this->closeIfEmpty($team);
        }
    }

    private function recordDeparture(Team $team, User $user, CarbonInterface $observedAt): void
    {
        if ($team->founder_id === $user->id) {
            $team->update(['founder_left_at' => $observedAt, 'founder_progression_id' => $user->solo_progression_id]);
        } elseif ($team->others_left_at === null || $observedAt->greaterThan($team->others_left_at)) {
            $team->update(['others_left_at' => $observedAt]);
        }
    }

    private function closeIfEmpty(Team $team): void
    {
        if (User::where('team_id', $team->id)->exists()) {
            return;
        }

        if ($this->belongsToFounder($team)) {
            $this->teamRepository->giveBackToFounder($team);
            Log::info('Team '.$team->id.' is empty: its progression went back to its founder.');

            return;
        }

        $team->delete();
        Log::info('Team '.$team->id.' has been soft-deleted as it is now empty.');
    }

    /**
     * The founder of an empty team gets its progression when they were the last one in it by the observed times, not by
     * the order the calls arrived. A departure can also be observed late, at the player's next login: with nothing done
     * by anyone else since the founder left, there is nobody's work to keep from them. Without a known time, as for a
     * founder gone before the times were kept, that is asked for the whole life of the team.
     */
    private function belongsToFounder(Team $team): bool
    {
        $founder = $team->founder;
        if ($founder === null) {
            return false;
        }

        $leftAt = $team->founder_left_at;
        if ($leftAt !== null && ($team->others_left_at === null || $team->others_left_at->lessThanOrEqualTo($leftAt))) {
            return true;
        }
        $since = $leftAt ?? $team->created_at;

        return $since !== null && ! $this->teamRepository->othersAdvancedAfter($team, $founder, $since);
    }

    /**
     * Handles disbanding a team: everyone leaves it at once.
     */
    public function handleTeamDisband(string $teamUuid): bool
    {
        return DB::transaction(function () use ($teamUuid) {
            $this->teamRepository->lockTeamChanges();
            $team = $this->teamRepository->findByUuid($teamUuid);
            if (! $team) {
                return false;
            }
            $this->teamRepository->lockPlayersAround([], [$teamUuid]);

            $now = now();
            foreach (User::where('team_id', $teamUuid)->orderBy('id')->get() as $member) {
                $member->forceFill(['team_id' => null, 'active_progression_id' => $member->solo_progression_id])->save();
                $this->recordDeparture($team, $member, $now);
            }
            $this->closeIfEmpty($team);

            return true;
        }, self::ATTEMPTS);
    }
}
