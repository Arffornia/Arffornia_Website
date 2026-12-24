<?php

namespace Tests\Feature\ProblemReports;

use App\Models\ProblemReport;
use Illuminate\Console\Scheduling\Schedule;

class PruneProblemReportsTest extends ProblemReportTestCase
{
    private function reportDaysAgo(int $days): ProblemReport
    {
        $report = ProblemReport::findOrFail($this->report());
        $report->forceFill(['created_at' => now()->subDays($days)])->save();

        return $report;
    }

    public function test_it_deletes_reports_older_than_90_days_and_keeps_the_others(): void
    {
        $this->freezeTime();
        $old = $this->reportDaysAgo(91);
        $recent = $this->reportDaysAgo(89);

        $this->artisan('problem-reports:prune')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }

    public function test_it_refuses_a_retention_below_one_day_instead_of_deleting_everything(): void
    {
        config(['problem_reports.retention_days' => 0]);
        $report = $this->reportDaysAgo(1);

        $this->artisan('problem-reports:prune')->assertFailed();

        $this->assertModelExists($report);
    }

    public function test_it_is_scheduled_daily(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'problem-reports:prune'));

        $this->assertSame('0 0 * * *', $event?->expression);
    }

    public function test_the_privacy_policy_names_the_same_retention(): void
    {
        foreach (['en' => 'Kept 90 days', 'fr' => 'Conservés 90 jours'] as $locale => $text) {
            $this->withUnencryptedCookie('locale', $locale)->get('/privacy')->assertSee($text);
        }
    }

    public function test_it_links_a_report_to_an_account_made_later(): void
    {
        $uuid = str_repeat('a', 32);
        $this->report(['player_uuid' => $uuid]);
        $account = $this->player(['uuid' => $uuid]);

        $this->artisan('problem-reports:prune')->assertSuccessful();

        $this->assertSame($account->id, ProblemReport::sole()->user_id);
    }
}
