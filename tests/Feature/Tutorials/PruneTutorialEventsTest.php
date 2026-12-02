<?php

namespace Tests\Feature\Tutorials;

use App\Models\TutorialEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PruneTutorialEventsTest extends TestCase
{
    use RefreshDatabase;

    private function eventDaysAgo(int $days): TutorialEvent
    {
        return TutorialEvent::create([
            'event_id' => (string) Str::uuid(),
            'player_uuid' => str_repeat('b', 32),
            'event' => 'tutorial_started',
            'tutorial' => 'arffornia:new_player',
            'version' => 1,
            'occurred_at' => now()->subDays($days),
        ]);
    }

    public function test_it_defaults_to_a_year_of_retention(): void
    {
        $this->assertSame(365, config('tutorial.telemetry_retention_days'));
    }

    public function test_it_deletes_events_older_than_the_retention_period(): void
    {
        $this->travelTo(now());
        $old = $this->eventDaysAgo(366);

        $this->artisan('tutorials:prune-events')->assertSuccessful();

        $this->assertModelMissing($old);
    }

    public function test_it_keeps_events_within_the_retention_period(): void
    {
        $this->travelTo(now());
        $recent = $this->eventDaysAgo(364);

        $this->artisan('tutorials:prune-events')->assertSuccessful();

        $this->assertModelExists($recent);
    }

    public function test_it_honours_a_configured_retention_period(): void
    {
        $this->travelTo(now());
        config(['tutorial.telemetry_retention_days' => 30]);
        $old = $this->eventDaysAgo(31);
        $recent = $this->eventDaysAgo(29);

        $this->artisan('tutorials:prune-events')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }

    public function test_it_is_a_no_op_when_run_again(): void
    {
        $this->travelTo(now());
        $this->eventDaysAgo(400);
        $kept = $this->eventDaysAgo(10);

        $this->artisan('tutorials:prune-events');
        $this->artisan('tutorials:prune-events')->expectsOutputToContain('Deleted 0');

        $this->assertModelExists($kept);
    }

    public function test_it_refuses_a_retention_below_one_day_instead_of_deleting_everything(): void
    {
        config(['tutorial.telemetry_retention_days' => 0]);
        $event = $this->eventDaysAgo(1);

        $this->artisan('tutorials:prune-events')->assertFailed();

        $this->assertModelExists($event);
    }

    public function test_it_is_scheduled_daily(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'tutorials:prune-events'));

        $this->assertSame('0 0 * * *', $event?->expression);
    }
}
