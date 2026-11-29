<?php

namespace Tests\Feature\Progression;

use App\Models\Milestone;
use App\Models\Progression;
use App\Models\User;
use App\Services\HomeService;
use App\Services\ProfileService;
use Illuminate\Support\Facades\DB;

/**
 * Every surface that counts a player's milestones reads the same thing: completions whose key is in the
 * published snapshot. Seed: a, b, c published. Ghost did a in game, and also has four completions keyed to an
 * older tree plus a legacy `completed_milestones` list with every draft row; Rival did a and b. Stale has only
 * old-tree completions.
 */
class MilestoneCountsAgreeTest extends ProgressionTestCase
{
    private User $ghost;

    private User $rival;

    private User $stale;

    protected function setUp(): void
    {
        parent::setUp();
        config(['progression.viewer' => 'api']);
        foreach (['a', 'b', 'c'] as $name) {
            $this->milestone(['name' => $name]);
        }
        $this->publish()->assertCreated();

        $this->ghost = $this->player(['name' => 'Ghost']);
        $this->rival = $this->player(['name' => 'Rival']);
        $this->stale = $this->player(['name' => 'Stale']);

        $this->sendEvents($this->ghost->active_progression_id, [[...$this->completed('evt-ghost-1', 'arffornia/a'), 'actor' => $this->ghost->uuid]])->assertOk();
        $this->sendEvents($this->rival->active_progression_id, [
            [...$this->completed('evt-rival-1', 'arffornia/a'), 'actor' => $this->rival->uuid],
            [...$this->completed('evt-rival-2', 'arffornia/b'), 'actor' => $this->rival->uuid],
        ])->assertOk();
        $this->oldTreeCompletions($this->ghost, ['mekanism/fundamentals', 'ae2/homelab', 'green_thumb/start', 'old/four']);
        $this->oldTreeCompletions($this->stale, ['mekanism/fundamentals', 'ae2/homelab']);
        Progression::whereKey($this->ghost->active_progression_id)->update(['completed_milestones' => Milestone::pluck('id')->all()]);

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    public function test_the_stats_tiles_rank_and_team_section_count_only_published_milestones(): void
    {
        $html = $this->withUnencryptedCookie('locale', 'en')->get('/progression/Ghost/stats')->assertOk()->getContent();

        $this->assertCell($html, 'data-stat="overall"', '1');
        $this->assertCell($html, 'data-stat="rank"', '#2');
        $this->assertStringContainsString('among 2 progressions', $html);
        $this->assertMatchesRegularExpression('#data-stage="1".*?aria-valuetext="1 / 3"#s', $html);
        $this->assertMatchesRegularExpression('#class="pstats-members".*?aria-valuetext="1 milestone"#s', $html);
    }

    public function test_the_stats_route_gives_the_same_numbers_as_the_page(): void
    {
        $this->getJson("/api/progressions/{$this->ghost->active_progression_id}/stats")
            ->assertOk()
            ->assertJsonPath('done', 1)
            ->assertJsonPath('rank', 2)
            ->assertJsonPath('ranked', 2)
            ->assertJsonPath('members.0.completed', 1)
            ->assertJsonPath('stages.0.done', 1);
    }

    public function test_the_team_page_lists_the_same_milestones(): void
    {
        $html = $this->withUnencryptedCookie('locale', 'en')->get('/progression/Ghost/team')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#data-member="Ghost".*?data-col="count">\s*1 milestone\s*<#s', $html);
        $this->assertStringNotContainsString('mekanism/fundamentals', $html);
    }

    public function test_the_home_podium_agrees_with_the_stats_pages(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'en')->get('/');

        $this->assertSame(1, preg_match('#data-board="milestones".*?(?=data-board="score")#s', $response->getContent(), $slide));
        $this->assertMatchesRegularExpression('#data-rank="1">.*?Rival</b><small>2 milestones<#s', $slide[0]);
        $this->assertMatchesRegularExpression('#data-rank="2">.*?Ghost</b><small>1 milestone<#s', $slide[0]);
        $this->assertStringNotContainsString('Stale', $slide[0]);
    }

    public function test_a_board_of_two_keeps_the_third_spot_as_a_free_place(): void
    {
        $html = $this->withUnencryptedCookie('locale', 'fr')->get('/')->assertOk()->getContent();

        $this->assertSame(1, preg_match('#data-board="milestones".*?(?=data-board="|</section>)#s', $html, $slide));
        $this->assertMatchesRegularExpression('#data-rank="3" data-free>.*?Place libre#s', $slide[0]);
        $this->assertStringNotContainsString('data-rank="1" data-free', $slide[0]);
    }

    public function test_a_player_with_only_old_tree_milestones_is_not_ranked(): void
    {
        $html = $this->withUnencryptedCookie('locale', 'en')->get('/progression/Stale/stats')->assertOk()->getContent();

        $this->assertCell($html, 'data-stat="overall"', '0');
        $this->assertCell($html, 'data-stat="rank"', '-');
        $this->assertStringContainsString('not ranked yet', $html);
        $this->getJson("/api/progressions/{$this->stale->active_progression_id}/stats")
            ->assertJsonPath('done', 0)
            ->assertJsonPath('ranked', 2)
            ->assertJsonPath('members', [['name' => 'Stale', 'completed' => 0]]);
    }

    public function test_the_admin_stats_count_only_progressions_active_in_the_published_tree(): void
    {
        $this->asService('admin')->getJson('/api/stats/progression')
            ->assertOk()
            ->assertJsonPath('active_progressions', 2);
    }

    public function test_a_publish_refreshes_the_cached_podium_at_once(): void
    {
        $this->get('/')->assertOk();
        $this->oldTreeCompletions($this->stale, ['arffornia/c']);

        $this->publish()->assertCreated();
        $this->flushHeaders();
        $html = $this->withUnencryptedCookie('locale', 'en')->get('/')->getContent();

        $this->assertSame(1, preg_match('#data-board="milestones".*?(?=data-board="score")#s', $html, $slide));
        $this->assertStringContainsString('Stale', $slide[0]);
    }

    public function test_the_home_tree_counts_come_from_the_published_snapshot_not_the_draft(): void
    {
        $this->milestone(['name' => 'draft only']);

        $stats = app(HomeService::class)->stats();

        $this->assertSame(3, $stats['milestones']);
    }

    public function test_the_profile_objective_is_named_from_the_snapshot_and_empty_outside_it(): void
    {
        $progression = Progression::find($this->ghost->active_progression_id);
        $draftOnly = $this->milestone(['name' => 'draft only']);

        $progression->update(['current_milestone_id' => Milestone::where('name', 'c')->value('id')]);
        $published = app(ProfileService::class)->profile($this->ghost->fresh(), null)['objective'];
        $progression->update(['current_milestone_id' => $draftOnly->id]);
        $outside = app(ProfileService::class)->profile($this->ghost->fresh(), null)['objective'];

        $this->assertSame(['c', null], [$published, $outside]);
    }

    public function test_a_placeholder_stage_name_is_not_repeated_next_to_the_french_badge(): void
    {
        $this->stage->update(['name' => 'Stage 1', 'name_fr' => null]);
        $this->publish()->assertCreated();
        $this->flushHeaders();

        $html = $this->withUnencryptedCookie('locale', 'fr')->get('/progression/Ghost/stats')->assertOk()->getContent();

        $this->assertStringContainsString('Palier 1', $html);
        $this->assertStringNotContainsString('Stage 1', $html);
    }

    private function oldTreeCompletions(User $player, array $keys): void
    {
        DB::table('progression_milestones')->insert(array_map(fn (string $key) => [
            'progression_id' => $player->active_progression_id, 'milestone_key' => $key,
            'completed_at' => now()->subWeek(), 'completed_by' => $player->uuid,
        ], $keys));
    }

    private function assertCell(string $html, string $attribute, string $expected): void
    {
        $this->assertMatchesRegularExpression('#' . preg_quote($attribute, '#') . '[^>]*>\s*' . preg_quote($expected, '#') . '\s*<#', $html);
    }
}
