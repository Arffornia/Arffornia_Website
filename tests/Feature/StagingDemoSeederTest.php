<?php

namespace Tests\Feature;

use App\Models\Stage;
use App\Models\User;
use Database\Seeders\E2ESeeder;
use Database\Seeders\StagingDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StagingDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_e2e_players_get_demo_names_and_skin_uuids(): void
    {
        $this->seed(E2ESeeder::class);

        $this->seed(StagingDemoSeeder::class);

        $gold = User::where('name', 'Brassworth')->firstOrFail();
        $this->assertSame('61699b2ed3274a019f1e0ea8c3f06bc6', $gold->uuid);
        $this->assertSame(0, User::where('name', 'like', 'E2E\_%')->count());
    }

    public function test_milestones_and_events_follow_the_new_uuid(): void
    {
        $this->seed(E2ESeeder::class);

        $this->seed(StagingDemoSeeder::class);

        $this->assertSame(0, DB::table('progression_milestones')->where('completed_by', 'like', '0000000000000000000000000000000%')->count());
        $this->assertSame(0, DB::table('progression_events')->where('actor', 'like', '0000000000000000000000000000000%')->count());
        $this->assertGreaterThan(0, DB::table('progression_milestones')->where('completed_by', '61699b2ed3274a019f1e0ea8c3f06bc6')->count());
    }

    public function test_running_it_twice_changes_nothing_more(): void
    {
        $this->seed(E2ESeeder::class);
        $this->seed(StagingDemoSeeder::class);
        $before = User::orderBy('id')->pluck('uuid', 'name')->all();

        $this->seed(StagingDemoSeeder::class);

        $this->assertSame($before, User::orderBy('id')->pluck('uuid', 'name')->all());
    }

    public function test_real_players_are_left_alone(): void
    {
        Stage::factory()->create();
        $player = User::factory()->create(['name' => 'RealOne', 'uuid' => '8267fbb3021b40ce93ea2a3c92feaa4c']);

        $this->seed(StagingDemoSeeder::class);

        $this->assertSame('RealOne', $player->fresh()->name);
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(\RuntimeException::class);
        $this->app->make(StagingDemoSeeder::class)->run();
    }
}
