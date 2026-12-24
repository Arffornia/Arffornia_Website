<?php

namespace Tests\Feature;

use App\Models\CrashReport;
use App\Models\ProblemReport;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlayerReportsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
        $this->author = User::factory()->create(['role' => 'user']);
        $this->admin = User::factory()->create(['role' => 'user,admin']);
        $this->withUnencryptedCookie('locale', 'en');
    }

    private function problem(array $attributes = []): ProblemReport
    {
        return ProblemReport::create($attributes + [
            'report_uuid' => (string) Str::uuid(), 'user_id' => $this->author->id, 'player_uuid' => $this->author->uuid,
            'message' => 'My Smelter stopped', 'context' => ['x' => 98765, 'target_block' => 'arffornia:smelter'], 'error_lines' => 'secret line',
        ]);
    }

    private function crash(array $attributes = []): CrashReport
    {
        return CrashReport::create($attributes + [
            'user_id' => $this->author->id, 'environment' => 'staging', 'comment' => 'Closed on the map', 'latest_log' => 'secret log',
        ]);
    }

    public static function kinds(): array
    {
        return ['problem from the game' => ['problem'], 'crash from the launcher' => ['crash']];
    }

    #[DataProvider('kinds')]
    public function test_a_new_report_is_shown_as_received_to_its_author(string $kind): void
    {
        $report = $this->{$kind}();

        $this->actingAs($this->author)->get('/reports')->assertOk()
            ->assertSee("data-report=\"{$kind}-{$report->id}\"", false)->assertSee('Received');
    }

    #[DataProvider('kinds')]
    public function test_the_author_reads_the_answer_an_admin_gave(string $kind): void
    {
        $report = $this->{$kind}();

        $this->actingAs($this->admin)->put("/admin/{$kind}-reports/{$report->id}/answer", ['status' => 'fixed', 'staff_reply' => '<b>Restart</b> the game'])
            ->assertRedirect("/admin/{$kind}-reports");

        $this->actingAs($this->author)->get('/reports')->assertSee('Fixed')->assertSee('<b>Restart</b> the game')->assertDontSee('<b>Restart</b>', false);
    }

    #[DataProvider('kinds')]
    public function test_another_player_sees_nothing_of_the_report(string $kind): void
    {
        $report = $this->{$kind}();
        $report->forceFill(['staff_reply' => 'For the author only'])->save();

        $this->actingAs(User::factory()->create(['role' => 'user']))->get('/reports')->assertOk()
            ->assertDontSee('data-report=', false)->assertDontSee('For the author only')->assertSee('No report yet');
    }

    #[DataProvider('kinds')]
    public function test_a_player_cannot_answer_their_own_report(string $kind): void
    {
        $report = $this->{$kind}();

        $this->actingAs($this->author)->put("/admin/{$kind}-reports/{$report->id}/answer", ['status' => 'fixed'])->assertForbidden();

        $this->assertSame('received', $report->fresh()->status->value);
    }

    public function test_the_page_leaves_out_positions_and_logs(): void
    {
        $this->problem();
        $this->crash();

        $this->actingAs($this->author)->get('/reports')->assertDontSee('98765')->assertDontSee('secret line')->assertDontSee('secret log');
    }

    public function test_a_report_sent_before_the_account_existed_is_found_by_its_minecraft_uuid(): void
    {
        $report = $this->problem(['user_id' => null]);

        $this->actingAs($this->author)->get('/reports')->assertSee("problem-{$report->id}");
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->get('/reports')->assertRedirect(route('login'));
    }

    public function test_only_the_owner_finds_the_page_from_a_profile(): void
    {
        $this->actingAs($this->author)->get('/profile')->assertSee(route('reports'), false);
        $this->actingAs($this->admin)->get("/profile/{$this->author->name}")->assertDontSee(route('reports'), false);
    }
}
