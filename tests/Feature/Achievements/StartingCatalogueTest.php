<?php

namespace Tests\Feature\Achievements;

use App\Achievements\AchievementCatalogue;
use App\Achievements\AchievementDocument;
use App\Achievements\AchievementLint;
use App\Models\Achievement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StartingCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private function documents(): array
    {
        return json_decode((string) file_get_contents(resource_path('achievements/catalogue.json')), true)['achievements'];
    }

    public function test_the_starting_catalogue_has_the_43_entries_of_spec_024_and_the_3_winter_lights_badges(): void
    {
        $this->assertCount(46, $this->documents());
    }

    public function test_at_most_four_entries_grant_a_title(): void
    {
        // Arrange
        $titles = [];

        // Act
        foreach ($this->documents() as $document) {
            foreach ([$document, ...($document['levels'] ?? [])] as $entry) {
                foreach ($entry['rewards'] ?? [] as $reward) {
                    if (($reward['type'] ?? null) === 'permission' && str_starts_with($reward['node'], 'arffornia.title.')) {
                        $titles[] = $document['id'];
                    }
                }
            }
        }

        // Assert
        $this->assertLessThanOrEqual(4, count($titles));
    }

    public function test_every_starting_entry_that_can_still_be_earned_passes_the_lint(): void
    {
        // Arrange
        $documents = $this->documents();
        $all = array_map(fn (array $d) => new AchievementDocument($d), $documents);
        $lint = new AchievementLint;

        // Act
        $findings = [];
        foreach ($documents as $document) {
            // Ended in November 2026 and kept as it was earned: it counted picked up items.
            if ($document['id'] === 'arffornia:pumpkin_patrol_2026') {
                continue;
            }
            foreach ($lint->lint($document, $all) as $finding) {
                $findings[] = $document['id'].': '.$finding->message;
            }
        }

        // Assert
        $this->assertSame([], $findings);
    }

    public function test_seeding_publishes_the_catalogue_and_retires_the_ended_pumpkin_patrol(): void
    {
        // Before the public opening, when the beta badges are still earnable
        $this->travelTo('2026-12-01 12:00:00');

        $this->artisan('achievements:seed-catalogue')->assertSuccessful();

        $this->assertSame(45, Achievement::where('status', Achievement::PUBLISHED)->count());
        $this->assertSame(Achievement::RETIRED, Achievement::find('arffornia:pumpkin_patrol_2026')->status);
    }

    public function test_the_beta_badges_retire_after_the_public_opening(): void
    {
        $this->travelTo('2027-02-03 12:00:00');

        $this->artisan('achievements:seed-catalogue')->assertSuccessful();

        $this->assertSame(Achievement::RETIRED, Achievement::find('arffornia:beta_tester')->status);
    }

    public function test_seeding_twice_changes_nothing(): void
    {
        $this->artisan('achievements:seed-catalogue');
        $version = app(AchievementCatalogue::class)->version();

        $this->artisan('achievements:seed-catalogue');

        $this->assertSame($version, app(AchievementCatalogue::class)->version());
    }

    public function test_winter_lights_badges_run_from_20_december_to_4_january_and_give_no_reward(): void
    {
        // Arrange
        $winterLights = array_values(array_filter($this->documents(), fn (array $d) => str_starts_with($d['id'], 'arffornia:winter_lights_2026_')));

        // Act
        $shapes = array_map(fn (array $d) => [$d['category'], $d['available'], $d['rewards'] ?? []], $winterLights);

        // Assert
        $this->assertCount(3, $winterLights);
        $this->assertSame(array_fill(0, 3, ['event', ['from' => '2026-12-20T18:00:00+01:00', 'until' => '2027-01-04T23:59:59+01:00'], []]), $shapes);
    }

    public function test_winter_lights_badges_stay_published_through_the_grace_day(): void
    {
        // Arrange
        $this->travelTo('2026-12-19 12:00:00');
        $this->artisan('achievements:seed-catalogue')->assertSuccessful();
        $this->travelTo('2027-01-05 20:00:00');

        // Act
        $this->artisan('achievements:nightly')->assertSuccessful();

        // Assert
        $this->assertSame(Achievement::PUBLISHED, Achievement::find('arffornia:winter_lights_2026_lanterns')->status);
    }

    public function test_winter_lights_badges_retire_once_the_grace_day_is_over(): void
    {
        // Arrange
        $this->travelTo('2026-12-19 12:00:00');
        $this->artisan('achievements:seed-catalogue')->assertSuccessful();
        $this->travelTo('2027-01-05 23:30:00');

        // Act
        $this->artisan('achievements:nightly')->assertSuccessful();

        // Assert
        $this->assertSame(Achievement::RETIRED, Achievement::find('arffornia:winter_lights_2026_lanterns')->status);
    }
}
