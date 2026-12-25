<?php

namespace Tests\Feature\Api;

use App\Models\Progression;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Whatever the order or the delay of the game server's calls, nobody loses what they did. Times are seconds of one
 * evening, the ones the game observed; the calls are made in the order the site receives them.
 */
class TeamProgressionLossTest extends ApiTestCase
{
    private const EVENING = 1_790_000_000;

    private function sync(User $player, ?string $teamUuid, int $second, ?User $owner = null): TestResponse
    {
        return $this->asService('team_editor')->putJson('/api/teams/player/sync', [
            'player_uuid' => $player->uuid,
            'team_uuid' => $teamUuid,
            'team_name' => $teamUuid === null ? null : 'Builders',
            'observed_at' => (self::EVENING + $second) * 1000,
            ...($owner === null ? [] : ['team_owner_uuid' => $owner->uuid]),
        ])->assertOk();
    }

    private function complete(int $progressionId, string $key, User $by, int $second): void
    {
        $at = Carbon::createFromTimestamp(self::EVENING + $second);
        DB::table('progression_milestones')->insert(['progression_id' => $progressionId, 'milestone_key' => $key, 'completed_at' => $at, 'completed_by' => $by->uuid]);
    }

    /** @return list<string> */
    private function goalsOf(User $player): array
    {
        return DB::table('progression_milestones')->where('progression_id', $player->refresh()->active_progression_id)
            ->orderBy('milestone_key')->pluck('milestone_key')->all();
    }

    /** @return array{User, User, string, int} a founder with one goal, their friend, the team and its progression */
    private function evening(): array
    {
        [$founder, $friend, $team] = [$this->player(), $this->player(), (string) Str::uuid()];
        $this->complete($founder->solo_progression_id, 't1.before', $founder, 0);
        $this->sync($founder, $team, 10);
        $this->sync($friend, $team, 20, $founder);

        return [$founder, $friend, $team, Team::findOrFail($team)->progression_id];
    }

    public function test_the_founder_keeps_the_evening_when_their_friends_earlier_departure_arrives_last(): void
    {
        [$founder, $friend, , $progressionId] = $this->evening();
        $this->complete($progressionId, 't2.evening', $friend, 50);

        $this->sync($founder, null, 110);
        $this->sync($friend, null, 100);

        $this->assertSame(['t1.before', 't2.evening'], $this->goalsOf($founder));
        $this->assertSame($progressionId, $founder->active_progression_id);
    }

    public function test_a_founder_who_came_back_keeps_what_they_did_alone(): void
    {
        [$founder, $friend, $team, $progressionId] = $this->evening();
        $this->sync($founder, null, 100);
        $this->complete($founder->refresh()->active_progression_id, 't2.alone', $founder, 150);
        $this->complete($progressionId, 't2.team', $friend, 150);
        $this->sync($founder, $team, 200);
        $this->sync($friend, null, 300);

        $this->sync($founder, null, 400);

        $this->assertSame(['t1.before', 't2.alone', 't2.team'], $this->goalsOf($founder));
    }

    public function test_a_founder_who_changed_team_during_an_outage_brings_their_real_progression(): void
    {
        [$founder, $friend] = [$this->player(), $this->player()];
        [$first, $second] = [(string) Str::uuid(), (string) Str::uuid()];
        $this->sync($founder, $first, 10);
        $this->complete($founder->refresh()->active_progression_id, 't1.first_team', $founder, 50);

        $this->sync($friend, $second, 120, $founder);
        $this->sync($founder, $second, 110, $founder);
        $this->assertSame(['t1.first_team'], $this->goalsOf($friend));
        $this->assertSame(['t1.first_team'], $this->goalsOf($founder));

        $this->sync($friend, null, 200);
        $this->sync($founder, null, 210);
        $this->assertSame(['t1.first_team'], $this->goalsOf($founder));
        $this->assertNotNull(Progression::find($founder->solo_progression_id));
    }
}
