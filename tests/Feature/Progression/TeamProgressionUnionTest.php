<?php

namespace Tests\Feature\Progression;

use App\Models\Progression;
use App\Models\User;
use App\Progression\PlayerStatsService;
use App\Progression\ProgressionStatsService;
use App\Repositories\HomeRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A founder goes back to their team and leaves last: what they did alone and what the team did become one progression. */
class TeamProgressionUnionTest extends ProgressionTestCase
{
    private const CORE = 'arffornia:seed_core';

    private User $founder;

    private User $friend;

    private string $team;

    private int $observedAt = 1_790_000_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stage->update(['threshold' => 1.0, 'module' => [['item' => self::CORE, 'count' => 10]]]);
        $this->milestone(['name' => 'a']);
        $this->milestone(['name' => 'b']);
        $this->milestone(['name' => 'c', 'stage_id' => $this->stage(2)->id]);
        $this->publish()->assertCreated();
        [$this->founder, $this->friend, $this->team] = [$this->player(), $this->player(), (string) Str::uuid()];
    }

    private function moveTo(User $player, ?string $team): void
    {
        $this->asService('team_editor')->putJson('/api/teams/player/sync', [
            'player_uuid' => $player->uuid, 'team_uuid' => $team, 'team_name' => 'Builders', 'observed_at' => $this->observedAt += 1000,
        ])->assertOk();
        $player->refresh();
    }

    private function deliver(int $progressionId, string $id, int $count, User $by): void
    {
        $this->sendEvents($progressionId, [['id' => $id, 'type' => 'module_delivered', 'stage' => 1, 'item' => self::CORE, 'count' => $count, 'actor' => $by->uuid]])
            ->assertJsonPath('results.0.status', 'applied');
    }

    private function finish(int $progressionId, string $id, string $key, User $by): void
    {
        $this->sendEvents($progressionId, [[...$this->completed($id, $key), 'actor' => $by->uuid]])->assertJsonPath('results.0.status', 'applied');
    }

    /**
     * 4 delivered before the team, then $alone by the founder on their own and $together by the friend in the team.
     *
     * @return array{int, int} the team's progression, and the one the founder played alone on
     */
    private function twoSides(int $alone, int $together): array
    {
        $this->deliver($this->founder->active_progression_id, 'dlv-before', 4, $this->founder);
        $this->moveTo($this->founder, $this->team);
        $this->moveTo($this->friend, $this->team);
        $this->moveTo($this->founder, null);
        $ids = [$this->friend->active_progression_id, $this->founder->active_progression_id];
        $this->deliver($ids[1], 'dlv-alone1', $alone, $this->founder);
        $this->finish($ids[1], 'evt-alone1', 'arffornia/a', $this->founder);
        $this->deliver($ids[0], 'dlv-team01', $together, $this->friend);
        $this->finish($ids[0], 'evt-team01', 'arffornia/b', $this->friend);

        return $ids;
    }

    private function founderLeavesLast(): void
    {
        $this->moveTo($this->founder, $this->team);
        $this->moveTo($this->friend, null);
        $this->moveTo($this->founder, null);
    }

    private function delivered(int $progressionId): int
    {
        return (int) DB::table('progression_deliveries')->where('progression_id', $progressionId)->sum('count');
    }

    public function test_what_was_delivered_before_the_team_counts_once(): void
    {
        [$team] = $this->twoSides(alone: 2, together: 3);

        $this->founderLeavesLast();

        $this->assertSame([$team, 9], [$this->founder->active_progression_id, $this->delivered($team)]);
    }

    public function test_deliveries_of_both_sides_stop_at_the_need_and_open_the_next_stage(): void
    {
        [$team] = $this->twoSides(alone: 5, together: 5);

        $this->founderLeavesLast();

        $this->assertSame(10, $this->delivered($team));
        $this->getJson("/api/progressions/{$team}/state")->assertOk()->assertJsonPath('open_stage', 2);
    }

    public function test_what_was_delivered_alone_is_still_counted_after_founding_another_team_with_it(): void
    {
        [$team, $alone] = $this->twoSides(alone: 2, together: 3);
        $guest = $this->player();
        $second = (string) Str::uuid();
        $this->moveTo($this->founder, $second);
        $this->moveTo($guest, $second);

        $this->founderLeavesLast();

        $this->assertSame([$team, 9], [$this->founder->active_progression_id, $this->delivered($team)]);
        $this->assertSame([$alone, 6], [$guest->refresh()->active_progression_id, $this->delivered($alone)]);
        $this->moveTo($guest, null);
        $this->assertSame([$alone, 9], [$this->founder->refresh()->active_progression_id, $this->delivered($alone)]);
        $this->getJson("/api/progression/{$team}")->assertOk()->assertJsonPath('id', $alone);
    }

    public function test_a_machine_placed_alone_still_reaches_a_live_progression(): void
    {
        [$team, $alone] = $this->twoSides(alone: 1, together: 1);
        $this->founderLeavesLast();

        $this->getJson("/api/progression/{$alone}")->assertOk()->assertJsonPath('id', $team)->assertJsonPath('retired', false);
        $this->getJson("/api/progressions/{$alone}/state")->assertOk()->assertJsonPath('progression_id', $team);
        $this->sendEvents($alone, [['id' => 'dlv-alone1', 'type' => 'module_delivered', 'stage' => 1, 'item' => self::CORE, 'count' => 1]])
            ->assertJsonPath('results.0.status', 'duplicate');
        $this->deliver($alone, 'dlv-after1', 2, $this->founder);
        $this->assertSame(8, $this->delivered($team));
    }

    public function test_the_unused_progression_keeps_its_rows_and_leaves_rankings_and_statistics(): void
    {
        [$team, $alone] = $this->twoSides(alone: 2, together: 3);
        $this->founderLeavesLast();

        $this->assertSame([$team, 6], [Progression::findOrFail($alone)->merged_into_id, $this->delivered($alone)]);
        $home = app(HomeRepository::class);
        $this->assertSame([6, 3], $home->topByDeliveries(3)->pluck('value')->map(fn ($n) => (int) $n)->all());
        $this->assertSame(1, app(PlayerStatsService::class)->stats(Progression::findOrFail($team))['ranked']);
        $stats = collect(app(ProgressionStatsService::class)->stats()['milestones']);
        $this->assertSame([1, 1], [$stats->firstWhere('key', 'arffornia/a')['completed'], $stats->firstWhere('key', 'arffornia/b')['completed']]);
        $this->assertSame([$this->founder->uuid], DB::table('progression_milestones')->where(['progression_id' => $team, 'milestone_key' => 'arffornia/a'])->pluck('completed_by')->all());
    }

    public function test_a_private_side_keeps_the_union_private(): void
    {
        [, $alone] = $this->twoSides(alone: 1, together: 1);
        Progression::whereKey($alone)->update(['is_public' => false]);

        $this->founderLeavesLast();

        $this->assertFalse($this->founder->activeProgression->is_public);
    }

    public function test_a_reset_team_does_not_find_its_old_progress_in_the_founders_copy(): void
    {
        config(['progression.allow_reset' => true]);
        $this->finish($this->founder->active_progression_id, 'evt-before', 'arffornia/a', $this->founder);
        $this->moveTo($this->founder, $this->team);
        $this->asService('progression_editor')->postJson('/api/progression/reset', ['player_uuid' => $this->founder->uuid])->assertOk();

        $this->moveTo($this->founder, null);

        $this->assertSame(0, DB::table('progression_milestones')->where('progression_id', $this->founder->active_progression_id)->count());
    }
}
