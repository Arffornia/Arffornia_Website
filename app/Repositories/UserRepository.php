<?php

namespace App\Repositories;

use App\Economy\Wallet;
use App\Models\Progression;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UserRepository
{
    /**
     * Get user by username
     *
     * @param  string  $username
     * @return User|null
     */
    public function getUserByName($username)
    {
        return User::where('name', $username)->first();
    }

    /** @return array<string, string> UUID by name of the players sharing a progression */
    public function uuidsByNameInProgression(int $progressionId): array
    {
        return User::where('active_progression_id', $progressionId)->pluck('uuid', 'name')->all();
    }

    /**
     * Get user by uuid
     *
     * @param  string  $uuid
     * @return User|null
     */
    public function getUserByUuid($uuid)
    {
        // Login must find the same account every time, also on a database that does not have the unique index yet.
        return User::where('uuid', $uuid)->orderBy('id')->first();
    }

    /**
     * Get size top voter player
     *
     * @return Collection<User>
     */
    public function getTopVoters(int $size)
    {
        return User::withCount('votes')
            ->orderByDesc('votes_count')
            ->limit($size)
            ->get();
    }

    /**
     * Get size top user by points
     *
     * @return Collection<User>
     */
    public function getTopUsersByPoint(int $size)
    {
        return User::where('show_in_rankings', true)
            ->orderByDesc('progress_point')
            ->limit($size)
            ->get();
    }

    /**
     * Creates the account of a player, or returns the one a parallel request has just created
     * (`wasRecentlyCreated` tells them apart).
     */
    public function createUser(string $name, string $uuid): User
    {
        try {
            return $this->insertUser($name, $uuid);
        } catch (UniqueConstraintViolationException $e) {
            return $this->getUserByUuid($uuid) ?? throw $e;
        }
    }

    private function insertUser(string $name, string $uuid): User
    {
        return DB::transaction(function () use ($name, $uuid) {
            $startStageId = Stage::where('number', 1)->first()->id;

            $progression = Progression::create([
                'max_stage_id' => $startStageId,
                'completed_milestones' => [],
            ]);

            $user = User::create([
                'name' => $name,
                'uuid' => $uuid,
                'progress_point' => 0,
                'stage_id' => $startStageId,
                'day_streak' => 0,
                'grade' => 'citizen',
                'role' => 'user',
                'solo_progression_id' => $progression->id,
                'active_progression_id' => $progression->id, // Default active progression is the player's solo progression
            ]);

            app(Wallet::class)->credit($user, (int) config('shop.starting_money'), Wallet::REASON_START, "start:user:{$user->id}");

            return $user;
        });
    }
}
