<?php

namespace Tests\Feature\Api;

use App\Models\Progression;
use App\Models\Stage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProgressionResetTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['progression.allow_reset' => true]);
    }

    public function test_reset_puts_the_active_progression_back_to_a_new_players(): void
    {
        // Arrange
        $second = Stage::factory()->create(['number' => 2]);
        $player = $this->player();
        $milestone = $this->milestone(['key' => 'test/reset_me']);
        $progression = $player->activeProgression;
        $progression->update([
            'completed_milestones' => [$milestone->id],
            'current_milestone_id' => $milestone->id,
            'max_stage_id' => $second->id,
            'open_stage' => 2,
            'evaluated_version' => 3,
        ]);
        DB::table('progression_milestones')->insert(['progression_id' => $progression->id, 'milestone_key' => 'test/reset_me', 'completed_at' => Carbon::now()]);
        DB::table('progression_deliveries')->insert(['progression_id' => $progression->id, 'stage_number' => 1, 'item' => 'minecraft:dirt', 'count' => 5]);
        DB::table('progression_events')->insert(['progression_id' => $progression->id, 'type' => 'stage_opened', 'stage_number' => 2, 'occurred_at' => Carbon::now()]);

        // Act
        $response = $this->asService('progression_editor')->postJson('/api/progression/reset', ['player_uuid' => $player->uuid]);

        // Assert
        $response->assertOk()->assertJson(['progression_id' => $progression->id]);
        $fresh = Progression::findOrFail($progression->id);
        $this->assertSame(
            [[], null, null, null, Stage::where('number', 1)->value('id'), 0, 0, 0],
            [
                $fresh->completed_milestones,
                $fresh->current_milestone_id,
                $fresh->open_stage,
                $fresh->evaluated_version,
                $fresh->max_stage_id,
                DB::table('progression_milestones')->where('progression_id', $progression->id)->count(),
                DB::table('progression_deliveries')->where('progression_id', $progression->id)->count(),
                DB::table('progression_events')->where('progression_id', $progression->id)->count(),
            ]
        );
    }

    public function test_reset_leaves_other_progressions_alone(): void
    {
        // Arrange
        $player = $this->player();
        $other = $this->player();
        $milestone = $this->milestone();
        $other->activeProgression->update(['completed_milestones' => [$milestone->id]]);

        // Act
        $this->asService('progression_editor')->postJson('/api/progression/reset', ['player_uuid' => $player->uuid])->assertOk();

        // Assert
        $this->assertSame([$milestone->id], Progression::findOrFail($other->active_progression_id)->completed_milestones);
    }

    public function test_reset_is_refused_when_the_site_does_not_allow_it(): void
    {
        // Arrange
        config(['progression.allow_reset' => false]);
        $player = $this->player();
        $milestone = $this->milestone();
        $player->activeProgression->update(['completed_milestones' => [$milestone->id]]);

        // Act
        $response = $this->asService('progression_editor')->postJson('/api/progression/reset', ['player_uuid' => $player->uuid]);

        // Assert
        $response->assertForbidden();
        $this->assertSame([$milestone->id], Progression::findOrFail($player->active_progression_id)->completed_milestones);
    }

    public function test_reset_of_a_team_progression_resets_it_for_every_member(): void
    {
        // Arrange
        $player = $this->player();
        $teammate = $this->player(['active_progression_id' => $player->active_progression_id]);
        $milestone = $this->milestone();
        $player->activeProgression->update(['completed_milestones' => [$milestone->id]]);

        // Act
        $this->asService('progression_editor')->postJson('/api/progression/reset', ['player_uuid' => $player->uuid])->assertOk();

        // Assert
        $this->assertSame([], $teammate->fresh()->activeProgression->completed_milestones);
    }

    public function test_reset_of_a_player_without_an_active_progression_returns_409(): void
    {
        $player = $this->player(['active_progression_id' => null]);

        $this->asService('progression_editor')
            ->postJson('/api/progression/reset', ['player_uuid' => $player->uuid])
            ->assertConflict();
    }

    public function test_reset_of_an_unknown_player_returns_404(): void
    {
        $this->asService('progression_editor')
            ->postJson('/api/progression/reset', ['player_uuid' => str_repeat('b', 32)])
            ->assertNotFound();
    }
}
