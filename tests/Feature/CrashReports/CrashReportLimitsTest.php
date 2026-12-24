<?php

namespace Tests\Feature\CrashReports;

use App\Models\CrashReport;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CrashReportLimitsTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
        $this->player = User::factory()->create();
        config(['services.discord.crash_webhook' => '']);
        Http::preventStrayRequests();
        Sanctum::actingAs($this->player, ['user']);
    }

    private function stored(?User $user, bool $underRetention = true): int
    {
        return CrashReport::create([
            'user_id' => $user?->id, 'environment' => 'staging', 'latest_log' => 'old', 'under_retention' => $underRetention,
        ])->id;
    }

    /** @param array<string, string> $texts */
    private function send(array $texts = ['latest_log' => 'new']): int
    {
        return $this->postJson('/api/crash-reports', ['environment' => 'staging', ...$texts])->assertCreated()->json('id');
    }

    public function test_only_the_newest_reports_of_an_account_are_kept(): void
    {
        config(['crash_reports.max_per_account' => 2]);
        $this->stored($this->player);
        $second = $this->stored($this->player);

        $newest = $this->send();

        $this->assertSame([$second, $newest], CrashReport::orderBy('id')->pluck('id')->all());
    }

    public function test_the_account_limit_leaves_the_reports_of_others(): void
    {
        config(['crash_reports.max_per_account' => 1]);
        $other = $this->stored(User::factory()->create());
        $orphan = $this->stored(null);

        $newest = $this->send();

        $this->assertSame([$other, $orphan, $newest], CrashReport::orderBy('id')->pluck('id')->all());
    }

    public function test_the_oldest_reports_leave_once_the_total_is_reached(): void
    {
        config(['crash_reports.max_total' => 2]);
        $this->stored(null);
        $second = $this->stored(User::factory()->create());

        $newest = $this->send();

        $this->assertSame([$second, $newest], CrashReport::orderBy('id')->pluck('id')->all());
    }

    public function test_reports_older_than_the_rule_stay_when_the_owner_keeps_them(): void
    {
        config(['crash_reports.max_per_account' => 1, 'crash_reports.max_total' => 1, 'crash_reports.prune_older_rows' => false]);
        $older = $this->stored($this->player, underRetention: false);
        $this->stored($this->player);

        $newest = $this->send();

        $this->assertSame([$older, $newest], CrashReport::orderBy('id')->pluck('id')->all());
    }

    public function test_a_limit_set_to_zero_still_keeps_the_report_just_sent(): void
    {
        config(['crash_reports.max_per_account' => 0, 'crash_reports.max_total' => 0]);

        $newest = $this->send();

        $this->assertSame([$newest], CrashReport::pluck('id')->all());
    }

    public function test_an_account_is_limited_per_day(): void
    {
        config(['ratelimit.crash_report_daily' => 6]);
        $this->freezeTime();
        for ($i = 0; $i < 5; $i++) {
            $this->send();
        }
        $this->travel(61)->minutes();
        $this->send();

        $this->postJson('/api/crash-reports', ['environment' => 'staging', 'latest_log' => 'x'])->assertTooManyRequests();
    }

    public function test_a_long_text_is_cut_to_its_size_in_bytes_and_stays_readable(): void
    {
        config(['crash_reports.max_text_bytes' => 10]);

        $this->send(['crash_report' => 'first ééééé', 'latest_log' => 'ééééé last']);

        $report = CrashReport::sole();
        $this->assertSame(['first éé', 'éé last'], [$report->crash_report, $report->latest_log]);
    }

    public function test_limits_have_safe_defaults(): void
    {
        $this->assertSame([20, 500, 1_048_576], [
            config('crash_reports.max_per_account'), config('crash_reports.max_total'), config('crash_reports.max_text_bytes'),
        ]);
        $this->assertSame(15, config('ratelimit.crash_report_daily'));
    }
}
