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

    public function test_the_starting_catalogue_has_the_26_entries_of_the_spec(): void
    {
        $this->assertCount(26, $this->documents());
    }

    public function test_every_starting_entry_passes_the_lint_against_the_rest(): void
    {
        // Arrange
        $documents = $this->documents();
        $all = array_map(fn (array $d) => new AchievementDocument($d), $documents);
        $lint = new AchievementLint();

        // Act
        $findings = [];
        foreach ($documents as $document) {
            foreach ($lint->lint($document, $all) as $finding) {
                $findings[] = $document['id'] . ': ' . $finding->message;
            }
        }

        // Assert
        $this->assertSame([], $findings);
    }

    public function test_seeding_publishes_the_catalogue_and_retires_the_ended_pumpkin_patrol(): void
    {
        $this->artisan('achievements:seed-catalogue')->assertSuccessful();

        $this->assertSame(25, Achievement::where('status', Achievement::PUBLISHED)->count());
        $this->assertSame(Achievement::RETIRED, Achievement::find('arffornia:pumpkin_patrol_2026')->status);
    }

    public function test_seeding_twice_changes_nothing(): void
    {
        $this->artisan('achievements:seed-catalogue');
        $version = app(AchievementCatalogue::class)->version();

        $this->artisan('achievements:seed-catalogue');

        $this->assertSame($version, app(AchievementCatalogue::class)->version());
    }
}
