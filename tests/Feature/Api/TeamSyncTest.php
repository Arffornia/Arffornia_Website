<?php

namespace Tests\Feature\Api;

use App\Models\Progression;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class TeamSyncTest extends ApiTestCase
{
    private function sync(User $player, ?string $teamUuid, int $observedAtMs, string $teamName = 'Builders', ?User $owner = null): TestResponse
    {
        return $this->asService('team_editor')->putJson('/api/teams/player/sync', [
            'player_uuid' => $player->uuid,
            'team_uuid' => $teamUuid,
            'team_name' => $teamUuid === null ? null : $teamName,
            'observed_at' => $observedAtMs,
            ...($owner === null ? [] : ['team_owner_uuid' => $owner->uuid]),
        ]);
    }

    /** A player who opened stage 2 with one goal done and part of a module delivered. */
    private function veteran(): User
    {
        $player = $this->player();
        $player->soloProgression->update(['open_stage' => 2]);
        DB::table('progression_milestones')->insert(['progression_id' => $player->solo_progression_id, 'milestone_key' => 't1.first', 'completed_at' => now(), 'completed_by' => $player->uuid]);
        DB::table('progression_deliveries')->insert(['progression_id' => $player->solo_progression_id, 'stage_number' => 2, 'item' => 'arffornia:core', 'count' => 5]);

        return $player;
    }

    /** @return array{open_stage: ?int, milestones: list<string>, delivered: int} */
    private function progressOf(?int $progressionId): array
    {
        return [
            'open_stage' => Progression::findOrFail($progressionId)->open_stage,
            'milestones' => DB::table('progression_milestones')->where('progression_id', $progressionId)->pluck('milestone_key')->all(),
            'delivered' => (int) DB::table('progression_deliveries')->where('progression_id', $progressionId)->sum('count'),
        ];
    }

    private const VETERAN_PROGRESS = ['open_stage' => 2, 'milestones' => ['t1.first'], 'delivered' => 5];

    public function test_a_new_team_takes_over_its_creators_progression_so_their_machines_keep_working(): void
    {
        $creator = $this->veteran();
        $friend = $this->player();
        $progressionId = $creator->active_progression_id;
        $teamUuid = (string) Str::uuid();

        $this->sync($creator, $teamUuid, 1_000)->assertOk();
        $this->sync($friend, $teamUuid, 1_000)->assertOk();

        $this->assertSame([$progressionId, $progressionId], [$creator->refresh()->active_progression_id, $friend->refresh()->active_progression_id]);
        $this->assertSame(self::VETERAN_PROGRESS, $this->progressOf($progressionId));
    }

    public function test_a_creator_who_leaves_friends_behind_finds_their_progress_as_it_was_when_the_team_began(): void
    {
        $creator = $this->veteran();
        $friend = $this->player();
        $teamUuid = (string) Str::uuid();
        $this->sync($creator, $teamUuid, 1_000)->assertOk();
        $this->sync($friend, $teamUuid, 1_000)->assertOk();
        $teamProgressionId = $friend->refresh()->active_progression_id;
        DB::table('progression_milestones')->insert(['progression_id' => $teamProgressionId, 'milestone_key' => 't2.team', 'completed_at' => now(), 'completed_by' => $friend->uuid]);

        $this->sync($creator, null, 2_000)->assertOk();

        $this->assertNotSame($teamProgressionId, $creator->refresh()->active_progression_id);
        $this->assertSame(self::VETERAN_PROGRESS, $this->progressOf($creator->active_progression_id));
    }

    public function test_the_kept_copy_does_not_count_a_goal_twice_for_its_player(): void
    {
        $creator = $this->veteran();

        $this->sync($creator, (string) Str::uuid(), 1_000)->assertOk();

        $this->assertSame(1, DB::table('progression_milestones')->where('completed_by', $creator->uuid)->count());
    }

    public function test_a_creator_who_leaves_last_takes_the_team_progression_back(): void
    {
        $creator = $this->veteran();
        $progressionId = $creator->active_progression_id;
        $teamUuid = (string) Str::uuid();
        $this->sync($creator, $teamUuid, 1_000)->assertOk();
        $copyId = $creator->refresh()->solo_progression_id;

        $this->sync($creator, null, 2_000)->assertOk();

        $creator->refresh();
        $this->assertSame([$progressionId, $progressionId], [$creator->solo_progression_id, $creator->active_progression_id]);
        $this->assertSame($progressionId, Progression::findOrFail($copyId)->merged_into_id);
        $this->assertDatabaseMissing('teams', ['id' => $teamUuid]);
    }

    public function test_a_lone_creator_brings_their_progression_from_one_new_team_to_the_next(): void
    {
        $creator = $this->veteran();
        $progressionId = $creator->active_progression_id;
        $this->sync($creator, (string) Str::uuid(), 1_000)->assertOk();

        $this->sync($creator, (string) Str::uuid(), 2_000)->assertOk();

        $this->assertSame($progressionId, $creator->refresh()->active_progression_id);
    }

    public function test_a_friend_who_played_on_and_leaves_last_does_not_take_the_team_progression(): void
    {
        $creator = $this->veteran();
        $friend = $this->player();
        $ownProgressionId = $friend->solo_progression_id;
        $teamUuid = (string) Str::uuid();
        $this->sync($creator, $teamUuid, 1_000)->assertOk();
        $this->sync($friend, $teamUuid, 1_000)->assertOk();
        $this->sync($creator, null, 2_000)->assertOk();
        DB::table('progression_milestones')->insert(['progression_id' => $friend->refresh()->active_progression_id, 'milestone_key' => 't2.later', 'completed_at' => now(), 'completed_by' => $friend->uuid]);

        $this->sync($friend, null, 3_000)->assertOk();

        $this->assertSame($ownProgressionId, $friend->refresh()->active_progression_id);
        $this->assertSoftDeleted('teams', ['id' => $teamUuid]);
    }

    public function test_a_friend_announced_before_the_owner_still_gets_the_owners_progression(): void
    {
        $owner = $this->veteran();
        $friend = $this->player();
        $progressionId = $owner->active_progression_id;
        $teamUuid = (string) Str::uuid();

        $this->sync($friend, $teamUuid, 1_000, owner: $owner)->assertOk();
        $this->sync($owner, $teamUuid, 2_000, owner: $owner)->assertOk();

        $this->assertSame([$progressionId, $progressionId], [$friend->refresh()->active_progression_id, $owner->refresh()->active_progression_id]);
    }

    public function test_joining_a_team_switches_to_the_team_progression(): void
    {
        $player = $this->player();
        $teamUuid = (string) Str::uuid();

        $this->sync($player, $teamUuid, 1_000)->assertOk()->assertJsonStructure(['message']);

        $player->refresh();
        $this->assertSame(Team::find($teamUuid)->progression_id, $player->active_progression_id);
    }

    public function test_moving_from_team_a_to_b_soft_deletes_a_when_it_becomes_empty(): void
    {
        $creator = $this->player();
        $player = $this->player();
        $teamA = (string) Str::uuid();
        $teamB = (string) Str::uuid();
        $this->sync($creator, $teamA, 1_000)->assertOk();
        $this->sync($player, $teamA, 1_000)->assertOk();
        $this->sync($creator, null, 1_500)->assertOk();
        DB::table('progression_milestones')->insert(['progression_id' => $player->refresh()->active_progression_id, 'milestone_key' => 't2.later', 'completed_at' => now(), 'completed_by' => $player->uuid]);

        $this->sync($player, $teamB, 2_000)->assertOk();

        $this->assertSoftDeleted('teams', ['id' => $teamA]);
    }

    public function test_moving_from_team_a_to_b_keeps_a_when_members_remain(): void
    {
        $player = $this->player();
        $teammate = $this->player();
        $teamA = (string) Str::uuid();
        $this->sync($player, $teamA, 1_000)->assertOk();
        $this->sync($teammate, $teamA, 1_000)->assertOk();

        $this->sync($player, (string) Str::uuid(), 2_000)->assertOk();

        $this->assertNotSoftDeleted('teams', ['id' => $teamA]);
    }

    public function test_an_older_observation_arriving_late_is_ignored(): void
    {
        $player = $this->player();
        $teamB = (string) Str::uuid();
        $this->sync($player, $teamB, 2_000)->assertOk();

        $this->sync($player, null, 1_000)->assertOk();

        $player->refresh();
        $this->assertSame($teamB, $player->team_id);
    }

    public function test_replaying_the_same_sync_changes_nothing(): void
    {
        $player = $this->player();
        $teamUuid = (string) Str::uuid();
        $this->sync($player, $teamUuid, 1_000)->assertOk();
        $progressionId = $player->refresh()->active_progression_id;

        $this->sync($player, $teamUuid, 1_500)->assertOk();

        $this->assertSame($progressionId, $player->refresh()->active_progression_id);
    }

    public function test_leaving_restores_the_untouched_solo_progression(): void
    {
        $player = $this->player();
        $soloProgressionId = $player->solo_progression_id;
        $teamUuid = (string) Str::uuid();
        $this->sync($this->player(), $teamUuid, 1_000)->assertOk();
        $this->sync($player, $teamUuid, 1_000)->assertOk();

        $this->sync($player, null, 2_000)->assertOk();

        $this->assertSame($soloProgressionId, $player->refresh()->active_progression_id);
    }

    public function test_login_sync_repairs_a_stale_state(): void
    {
        $player = $this->player();
        $staleTeam = (string) Str::uuid();
        $this->sync($player, $staleTeam, 1_000)->assertOk();

        $this->sync($player, null, 5_000)->assertOk();

        $player->refresh();
        $this->assertNull($player->team_id);
        $this->assertNull(Team::find($staleTeam));
    }

    public function test_rejoining_a_soft_deleted_team_restores_its_progression(): void
    {
        $player = $this->player();
        $teamUuid = (string) Str::uuid();
        $this->sync($player, $teamUuid, 1_000)->assertOk();
        $teamProgressionId = Team::find($teamUuid)->progression_id;
        $this->sync($player, null, 2_000)->assertOk();

        $this->sync($player, $teamUuid, 3_000)->assertOk();

        $this->assertSame($teamProgressionId, $player->refresh()->active_progression_id);
    }

    public function test_unknown_player_returns_404(): void
    {
        $this->asService('team_editor')->putJson('/api/teams/player/sync', [
            'player_uuid' => str_repeat('a', 32),
            'team_uuid' => null,
            'observed_at' => 1_000,
        ])->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_team_name_is_required_with_a_team(): void
    {
        $player = $this->player();

        $this->asService('team_editor')->putJson('/api/teams/player/sync', [
            'player_uuid' => $player->uuid,
            'team_uuid' => (string) Str::uuid(),
            'observed_at' => 1_000,
        ])->assertUnprocessable();
    }
}
