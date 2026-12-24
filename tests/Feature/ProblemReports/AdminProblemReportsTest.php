<?php

namespace Tests\Feature\ProblemReports;

use App\Models\ProblemReport;
use App\Models\User;
use App\Support\ReportStatus;
use PHPUnit\Framework\Attributes\TestWith;

class AdminProblemReportsTest extends ProblemReportTestCase
{
    private User $admin;

    private ProblemReport $problem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->player(['role' => 'user,admin']);
        $this->problem = ProblemReport::findOrFail($this->report([
            'message' => '<script>alert(1)</script> door', 'screenshot' => self::JPEG,
        ]));
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
    }

    public function test_admin_sees_open_reports_in_the_list(): void
    {
        $this->actingAs($this->admin)->get('/admin/problem-reports')
            ->assertOk()
            ->assertSee('Steve')
            ->assertSee('arffornia:smelter')
            ->assertSee(route('admin.problem-reports.show', $this->problem), false);
    }

    #[TestWith(['en', 'Machine state'])]
    #[TestWith(['fr', 'État de la machine'])]
    public function test_admin_sees_one_report_in_their_language_with_escaped_text(string $locale, string $label): void
    {
        $this->actingAs($this->admin)->withUnencryptedCookie('locale', $locale)->get("/admin/problem-reports/{$this->problem->id}")
            ->assertOk()
            ->assertSee($label)
            ->assertSee('120 64 -310')
            ->assertSee('3100 / 6144 MB')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_the_screenshot_is_served_as_an_inert_private_image(): void
    {
        $response = $this->actingAs($this->admin)->get("/admin/problem-reports/{$this->problem->id}/screenshot");

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(base64_decode(self::JPEG), $response->getContent());
    }

    public function test_a_report_without_a_screenshot_has_no_image(): void
    {
        $this->problem->forceFill(['screenshot' => null])->save();

        $this->actingAs($this->admin)->get("/admin/problem-reports/{$this->problem->id}/screenshot")->assertNotFound();
    }

    public function test_a_fixed_report_moves_to_the_other_list(): void
    {
        $url = route('admin.problem-reports.show', $this->problem);

        $this->actingAs($this->admin)->put("/admin/problem-reports/{$this->problem->id}/answer", ['status' => 'fixed'])
            ->assertRedirect('/admin/problem-reports');

        $this->get('/admin/problem-reports')->assertDontSee($url, false);
        $this->get('/admin/problem-reports?status=fixed')->assertSee($url, false);
    }

    public function test_a_report_being_looked_at_stays_in_the_first_list(): void
    {
        $this->actingAs($this->admin)->put("/admin/problem-reports/{$this->problem->id}/answer", ['status' => 'in_progress']);

        $this->get('/admin/problem-reports')->assertSee(route('admin.problem-reports.show', $this->problem), false)->assertSee('Being looked at');
    }

    #[TestWith([['status' => 'closed']])]
    #[TestWith([['staff_reply' => 'No status']])]
    public function test_an_invalid_answer_changes_nothing(array $answer): void
    {
        $this->actingAs($this->admin)->from('/admin')->put("/admin/problem-reports/{$this->problem->id}/answer", $answer)
            ->assertSessionHasErrors('status');

        $this->assertSame(ReportStatus::Received, $this->problem->fresh()->status);
    }

    public function test_an_answer_over_500_characters_is_refused(): void
    {
        $this->actingAs($this->admin)->put("/admin/problem-reports/{$this->problem->id}/answer", ['status' => 'fixed', 'staff_reply' => str_repeat('a', 501)])
            ->assertSessionHasErrors('staff_reply');
    }

    public function test_admin_can_delete_a_report(): void
    {
        $this->actingAs($this->admin)->delete("/admin/problem-reports/{$this->problem->id}")->assertRedirect('/admin/problem-reports');

        $this->assertModelMissing($this->problem);
    }

    #[TestWith(['get', ''])]
    #[TestWith(['get', '/{id}'])]
    #[TestWith(['get', '/{id}/screenshot'])]
    #[TestWith(['put', '/{id}/answer'])]
    #[TestWith(['delete', '/{id}'])]
    public function test_a_player_cannot_reach_any_admin_page(string $method, string $path): void
    {
        $url = '/admin/problem-reports'.str_replace('{id}', (string) $this->problem->id, $path);

        $this->actingAs($this->reporter)->{$method}($url)->assertForbidden();

        $this->assertModelExists($this->problem);
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->get("/admin/problem-reports/{$this->problem->id}/screenshot")->assertRedirect();
    }
}
