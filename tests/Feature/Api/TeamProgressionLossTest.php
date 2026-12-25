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

    public function test_a_founder_who_left_first_does_not_get_what_the_others_did_later(): void
    {
        [$founder, $friend, , $progressionId] = $this->evening();
        $this->complete($progressionId, 't2.later', $friend, 150);

        // The friend's departure arrives first, though they left last.
        $this->sync($friend, null, 200);
        $this->sync($founder, null, 100);

        $this->assertSame(['t1.before'], $this->goalsOf($founder));
        $this->assertNotSame($progressionId, $founder->active_progression_id);
    }

    /** Teams founded before the times were kept: the founder is gone, and nobody knows since when. */
    public function test_a_founder_gone_since_an_unknown_time_gets_the_team_back_only_if_nobody_else_advanced_it(): void
    {
        foreach ([[], ['t2.friend']] as $friendDid) {
            [$founder, $friend, $team, $progressionId] = $this->evening();
            $this->sync($founder, null, 100);
            Team::whereKey($team)->update(['founder_left_at' => null, 'created_at' => Carbon::createFromTimestamp(self::EVENING + 10)]);
            foreach ($friendDid as $goal) {
                $this->complete($progressionId, $goal, $friend, 50);
            }

            $this->sync($friend, null, 200);

            $this->assertSame(['t1.before'], $this->goalsOf($founder));
            $this->assertSame($friendDid === [], $founder->active_progression_id === $progressionId);
            $this->assertSame($friendDid !== [], Team::onlyTrashed()->whereKey($team)->where('founder_id', $founder->id)->exists());
        }
    }

    public function test_the_latest_departure_of_the_others_counts_whichever_arrives_last(): void
    {
        [$founder, $friend, $team, $progressionId] = $this->evening();
        $third = $this->player();
        $this->sync($third, $team, 30, $founder);
        $this->complete($progressionId, 't2.later', $friend, 150);

        $this->sync($friend, null, 200);
        $this->sync($founder, null, 100);
        $this->sync($third, null, 90);

        $this->assertSame(['t1.before'], $this->goalsOf($founder));
    }

    /** A retry of the current mod, and a login, send the time of the retry instead of the time of the departure. */
    public function test_a_departure_only_observed_later_still_leaves_the_evening_to_the_founder(): void
    {
        [$founder, $friend, , $progressionId] = $this->evening();
        $this->complete($progressionId, 't2.evening', $friend, 50);

        $this->sync($founder, null, 100);
        $this->sync($friend, null, 86_400);

        $this->assertSame([$progressionId, ['t1.before', 't2.evening']], [$founder->refresh()->active_progression_id, $this->goalsOf($founder)]);
    }

    public function test_every_order_of_the_same_calls_leaves_everyone_their_work(): void
    {
        foreach ($this->permutations([0, 1, 2, 3, 4]) as $order) {
            [$founder, $friend, , $progressionId] = $this->evening();
            $this->complete($progressionId, 't2.evening', $friend, 50);
            $guest = $this->player();
            $this->complete($guest->solo_progression_id, 't1.guest', $guest, 0);
            $second = (string) Str::uuid();
            $calls = [
                fn () => $this->sync($friend, null, 100),
                fn () => $this->sync($founder, null, 110),
                fn () => $this->sync($founder, $second, 120, $founder),
                fn () => $this->sync($guest, $second, 130, $founder),
                fn () => $this->sync($guest, null, 140),
            ];

            foreach ($order as $call) {
                $calls[$call]();
            }
            $label = implode(',', $order);
            $this->assertSame(['t1.before', 't2.evening'], $this->goalsOf($founder), "in the second team, order {$label}");
            $this->sync($founder, null, 150);

            $this->assertSame(['t1.before', 't2.evening'], $this->goalsOf($founder), "alone again, order {$label}");
            $this->assertSame($progressionId, $founder->solo_progression_id, "machines, order {$label}");
            $this->assertSame(['t1.guest'], $this->goalsOf($guest), "guest, order {$label}");
        }
    }

    /**
     * @param  list<int>  $items
     * @return iterable<list<int>>
     */
    private function permutations(array $items): iterable
    {
        if ($items === []) {
            yield [];
        }
        foreach ($items as $index => $item) {
            foreach ($this->permutations(array_values(array_diff_key($items, [$index => true]))) as $rest) {
                yield [$item, ...$rest];
            }
        }
    }

    public function test_the_evening_goes_to_a_founder_who_founded_and_left_another_team_meanwhile(): void
    {
        [$founder, $friend, , $progressionId] = $this->evening();
        $this->complete($progressionId, 't2.evening', $friend, 50);
        $guest = $this->player();
        $second = (string) Str::uuid();
        $this->sync($founder, $second, 120);
        $this->sync($guest, $second, 130, $founder);
        $this->sync($founder, null, 140);

        $this->sync($friend, null, 100);

        $this->assertSame(['t1.before', 't2.evening'], $this->goalsOf($founder));
        $this->assertSame($progressionId, $founder->active_progression_id);
        $this->assertSame(['t1.before'], $this->goalsOf($guest));
    }

    public function test_replaying_every_call_changes_nothing(): void
    {
        [$founder, $friend, $team, $progressionId] = $this->evening();
        $calls = [fn () => $this->sync($founder, null, 110), fn () => $this->sync($friend, null, 100), fn () => $this->sync($friend, $team, 20, $founder), fn () => $this->sync($founder, $team, 10)];
        foreach ($calls as $call) {
            $call();
        }
        $state = fn () => [User::orderBy('id')->get()->toArray(), Progression::orderBy('id')->get()->toArray(), Team::withTrashed()->count()];
        $before = $state();

        foreach ([...$calls, ...array_reverse($calls)] as $call) {
            $call();
        }

        $this->assertEquals($before, $state());
        $this->assertSame($progressionId, $founder->refresh()->active_progression_id);
    }

    public function test_a_friend_whose_arrival_comes_after_the_founder_took_everything_back_does_not_take_it_again(): void
    {
        [$founder, $friend, $team] = [$this->player(), $this->player(), (string) Str::uuid()];
        $this->complete($founder->solo_progression_id, 't1.founder', $founder, 0);
        $this->complete($friend->solo_progression_id, 't1.friend', $friend, 0);
        $this->sync($founder, $team, 10);
        $this->sync($founder, null, 100);

        $this->sync($friend, $team, 20, $founder);

        $this->assertSame(['t1.founder'], $this->goalsOf($founder));
        $this->assertSame($founder->solo_progression_id, $founder->active_progression_id);
        $this->sync($friend, null, 30);
        $this->assertSame(['t1.friend'], $this->goalsOf($friend));
    }

    public function test_giving_the_team_away_and_leaving_costs_neither_player_their_own_progress(): void
    {
        [$founder, $friend, , $progressionId] = $this->evening();
        $this->complete($friend->solo_progression_id, 't1.friend', $friend, 0);

        // The friend owns the team from here on; the site only sees the departures.
        $this->sync($founder, null, 100);
        $this->complete($progressionId, 't2.later', $friend, 150);
        $this->sync($friend, null, 200);

        $this->assertSame([['t1.before'], ['t1.friend']], [$this->goalsOf($founder), $this->goalsOf($friend)]);
        $this->assertNotNull(Progression::find($progressionId));
    }

    public function test_disbanding_gives_the_progression_back_to_the_founder(): void
    {
        [$founder, $friend, $team, $progressionId] = $this->evening();
        $this->complete($progressionId, 't2.evening', $friend, 50);

        $this->asService('team_editor')->postJson('/api/teams/disband', ['team_uuid' => $team])->assertOk();

        $this->assertSame(['t1.before', 't2.evening'], $this->goalsOf($founder));
        $this->assertSame([], $this->goalsOf($friend));
    }

    public function test_calls_a_few_milliseconds_apart_keep_their_order(): void
    {
        $player = $this->player();
        $team = (string) Str::uuid();
        $send = fn (?string $teamUuid, int $ms) => $this->asService('team_editor')->putJson('/api/teams/player/sync', [
            'player_uuid' => $player->uuid, 'team_uuid' => $teamUuid, 'team_name' => 'Builders', 'observed_at' => self::EVENING * 1000 + $ms,
        ])->assertOk();

        $send($team, 800);
        $send(null, 200);

        $this->assertSame($team, $player->refresh()->team_id);
    }

    /** A mod from before the owner was sent: the friend founds the team, and the founder's own work comes back. */
    public function test_a_mod_that_does_not_name_the_owner_loses_nothing_either(): void
    {
        [$founder, $friend] = [$this->player(), $this->player()];
        [$first, $second] = [(string) Str::uuid(), (string) Str::uuid()];
        $this->sync($founder, $first, 10);
        $this->complete($founder->refresh()->active_progression_id, 't1.first_team', $founder, 50);

        $this->sync($friend, $second, 120);
        $this->sync($founder, $second, 110);
        $this->sync($founder, null, 200);
        $this->sync($friend, null, 210);

        $this->assertSame(['t1.first_team'], $this->goalsOf($founder));
    }

    public function test_the_api_does_not_show_how_progressions_were_joined(): void
    {
        [$founder] = $this->evening();

        $this->getJson("/api/progression/{$founder->refresh()->solo_progression_id}")->assertOk()
            ->assertJsonMissingPath('merged_into_id');
    }
}
