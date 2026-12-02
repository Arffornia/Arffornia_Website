<?php

namespace Tests\Feature\CrashReports;

use App\Models\CrashReport;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCrashReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CrashReport $report;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
        $this->admin = User::factory()->create(['role' => 'user,admin']);
        $this->report = CrashReport::create([
            'user_id' => User::factory()->create(['name' => 'Alex'])->id,
            'environment' => 'staging',
            'launcher_version' => '5.2.0-beta.7',
            'exit_code' => 1,
            'comment' => '<script>alert(1)</script>',
            'first_exception' => 'java.lang.Throwable: Manually triggered debug crash',
            'crash_report' => "---- Minecraft Crash Report ----\nDescription: Manually triggered debug crash",
            'latest_log' => '[21:00:00] [Render thread/INFO]: Stopping!',
        ]);
    }

    public function test_admin_sees_the_list_of_crash_reports(): void
    {
        $this->actingAs($this->admin)->get('/admin/crash-reports')
            ->assertOk()
            ->assertSee('Alex')
            ->assertSee('java.lang.Throwable: Manually triggered debug crash')
            ->assertSee(route('admin.crash-reports.show', $this->report), false);
    }

    public function test_admin_sees_one_report_with_its_files_and_escaped_comment(): void
    {
        $this->actingAs($this->admin)->get("/admin/crash-reports/{$this->report->id}")
            ->assertOk()
            ->assertSee('---- Minecraft Crash Report ----')
            ->assertSee('[21:00:00] [Render thread/INFO]: Stopping!')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_player_without_admin_role_cannot_open_crash_reports(): void
    {
        $player = User::factory()->create(['role' => 'user']);

        $this->actingAs($player)->get('/admin/crash-reports')->assertForbidden();
        $this->actingAs($player)->get("/admin/crash-reports/{$this->report->id}")->assertForbidden();
    }

    public function test_guest_is_sent_to_login_from_crash_reports(): void
    {
        $this->get('/admin/crash-reports')->assertRedirect();
    }

    public function test_unknown_report_is_not_found(): void
    {
        $this->actingAs($this->admin)->get('/admin/crash-reports/999999')->assertNotFound();
    }
}
