<?php

namespace Tests\Feature\CrashReports;

use App\Models\CrashReport;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PruneCrashReportsTest extends TestCase
{
    use RefreshDatabase;

    private function reportDaysAgo(int $days, bool $underRetention = true): CrashReport
    {
        $report = CrashReport::create(['environment' => 'staging', 'latest_log' => 'boom', 'under_retention' => $underRetention]);
        $report->forceFill(['created_at' => now()->subDays($days)])->save();

        return $report;
    }

    public function test_it_deletes_reports_older_than_90_days_and_keeps_the_others(): void
    {
        $this->freezeTime();
        $old = $this->reportDaysAgo(91);
        $recent = $this->reportDaysAgo(89);

        $this->artisan('crash-reports:prune')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }

    public function test_it_keeps_the_rows_stored_before_the_rule_when_told_to(): void
    {
        config(['crash_reports.prune_older_rows' => false]);
        $older = $this->reportDaysAgo(400, underRetention: false);

        $this->artisan('crash-reports:prune')->assertSuccessful();

        $this->assertModelExists($older);
    }

    public function test_a_row_stored_without_the_mark_counts_as_older(): void
    {
        config(['crash_reports.prune_older_rows' => false]);
        DB::table('crash_reports')->insert(['environment' => 'staging', 'latest_log' => 'boom', 'created_at' => now()->subDays(400)]);

        $this->artisan('crash-reports:prune')->assertSuccessful();

        $this->assertDatabaseCount('crash_reports', 1);
    }

    public function test_it_deletes_the_rows_stored_before_the_rule_by_default(): void
    {
        $older = $this->reportDaysAgo(91, underRetention: false);
        $recent = $this->reportDaysAgo(89, underRetention: false);

        $this->artisan('crash-reports:prune')->assertSuccessful();

        $this->assertModelMissing($older);
        $this->assertModelExists($recent);
    }

    public function test_a_report_received_now_falls_under_the_rule(): void
    {
        Stage::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/crash-reports', ['environment' => 'staging', 'latest_log' => 'boom'])->assertCreated();

        $this->assertTrue(CrashReport::sole()->under_retention);
    }

    public function test_off_and_no_leave_the_older_rows_switch_off(): void
    {
        foreach (['off', 'no', 'false', '0', ''] as $value) {
            Env::getRepository()->set('CRASH_REPORT_PRUNE_OLDER_ROWS', $value);

            $this->assertFalse((require config_path('crash_reports.php'))['prune_older_rows'], "value '$value'");
        }
        Env::getRepository()->clear('CRASH_REPORT_PRUNE_OLDER_ROWS');
    }

    public function test_it_refuses_a_retention_below_one_day_instead_of_deleting_everything(): void
    {
        config(['crash_reports.retention_days' => 0]);
        $report = $this->reportDaysAgo(1);

        $this->artisan('crash-reports:prune')->assertFailed();

        $this->assertModelExists($report);
    }

    public function test_it_is_scheduled_daily(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'crash-reports:prune'));

        $this->assertSame('0 0 * * *', $event?->expression);
    }

    public function test_the_privacy_policy_states_the_retention_and_the_older_reports_kept(): void
    {
        config(['crash_reports.prune_older_rows' => false]);
        foreach (['en' => 'still kept', 'fr' => 'encore conservés'] as $locale => $older) {
            $this->withUnencryptedCookie('locale', $locale)->get('/privacy')
                ->assertSee($older)
                ->assertDontSee(':older_crash_reports');
        }

        config(['crash_reports.prune_older_rows' => true]);

        $this->withUnencryptedCookie('locale', 'en')->get('/privacy')
            ->assertSee('Crash reports you choose to send')
            ->assertDontSee('still kept')
            ->assertDontSee(':older_crash_reports');
    }
}
