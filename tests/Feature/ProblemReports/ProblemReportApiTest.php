<?php

namespace Tests\Feature\ProblemReports;

use App\Models\ProblemReport;
use App\Services\ProblemReportService;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

class ProblemReportApiTest extends ProblemReportTestCase
{
    public function test_game_server_stores_a_report_and_gets_its_number(): void
    {
        $body = $this->body(['screenshot' => self::JPEG]);

        $response = $this->asService('reward_service')->postJson('/api/problem-reports', $body);

        $report = ProblemReport::sole();
        $response->assertCreated()->assertExactJson(['number' => $report->id]);
        $this->assertSame(
            [$this->reporter->id, $this->reporter->uuid, $body['message'], $body['error_lines'][0], self::JPEG],
            [$report->user_id, $report->player_uuid, $report->message, $report->error_lines, $report->screenshot],
        );
        $this->assertEquals($body['context'], $report->context);
    }

    public function test_anonymous_request_is_rejected(): void
    {
        $this->postJson('/api/problem-reports', $this->body())->assertUnauthorized();

        $this->assertDatabaseCount('problem_reports', 0);
    }

    public function test_a_player_cannot_send_a_report_directly(): void
    {
        Sanctum::actingAs($this->reporter, ['user']);

        $this->postJson('/api/problem-reports', $this->body())->assertForbidden();

        $this->assertDatabaseCount('problem_reports', 0);
    }

    public function test_an_admin_cannot_send_a_report_in_a_players_name(): void
    {
        Sanctum::actingAs($this->player(['role' => 'user,admin']), ['admin']);

        $this->postJson('/api/problem-reports', $this->body())->assertForbidden();
    }

    public function test_a_service_without_the_game_server_role_is_refused(): void
    {
        $this->asService('nuvotifier_service')->postJson('/api/problem-reports', $this->body())->assertForbidden();
    }

    public function test_a_report_without_optional_parts_is_accepted(): void
    {
        $this->report(['context' => [], 'error_lines' => null]);

        $report = ProblemReport::sole();
        $this->assertSame([[], null, null], [$report->context, $report->error_lines, $report->screenshot]);
    }

    public function test_a_player_unknown_to_the_site_can_still_report(): void
    {
        $this->report(['player_uuid' => str_repeat('a', 32)]);

        $this->assertNull(ProblemReport::sole()->user_id);
    }

    public function test_a_repeated_report_gets_the_same_number_without_a_second_row(): void
    {
        $body = $this->body();
        $number = $this->asService('reward_service')->postJson('/api/problem-reports', $body)->json('number');

        $this->asService('reward_service')->postJson('/api/problem-reports', $body)
            ->assertOk()->assertExactJson(['number' => $number]);

        $this->assertDatabaseCount('problem_reports', 1);
    }

    /** Two requests with one id, both past the first lookup before either is stored. */
    #[TestWith([15])]
    #[TestWith([1])]
    public function test_a_repeat_that_races_the_first_request_gets_the_same_number(int $hourlyLimit): void
    {
        config(['problem_reports.max_per_hour' => $hourlyLimit]);
        $this->app->instance(ProblemReportService::class, new class extends ProblemReportService
        {
            private int $lookups = 0;

            public function findByReportUuid(string $reportUuid): ?ProblemReport
            {
                return ++$this->lookups <= 2 ? null : parent::findByReportUuid($reportUuid);
            }
        });
        $body = $this->body();
        $number = $this->report($body);

        $this->asService('reward_service')->postJson('/api/problem-reports', $body)
            ->assertOk()->assertExactJson(['number' => $number]);

        $this->assertDatabaseCount('problem_reports', 1);
    }

    public function test_blank_error_lines_are_skipped(): void
    {
        $this->report(['error_lines' => ['boom', '', "\t", 'at x']]);

        $this->assertSame("boom\nat x", ProblemReport::sole()->error_lines);
    }

    public function test_a_joined_emoji_stays_whole(): void
    {
        $this->report(['message' => "ok \u{1F469}\u{200D}\u{1F680}"]);

        $this->assertSame("ok \u{1F469}\u{200D}\u{1F680}", ProblemReport::sole()->message);
    }

    public function test_secrets_are_removed_from_the_machine_state(): void
    {
        $this->report(['context' => ['machine_state' => 'progress=0/200, host=203.0.113.7']]);

        $this->assertSame(['machine_state' => 'progress=0/200, host=[address]'], ProblemReport::sole()->context);
    }

    public function test_a_report_id_of_another_player_is_refused_without_its_number(): void
    {
        $body = $this->body();
        $this->asService('reward_service')->postJson('/api/problem-reports', $body)->assertCreated();

        $this->asService('reward_service')
            ->postJson('/api/problem-reports', ['player_uuid' => $this->player()->uuid] + $body)
            ->assertConflict()->assertJsonMissingPath('number');
    }

    public function test_secrets_are_removed_from_the_texts_before_storage(): void
    {
        $this->report([
            'message' => 'Kicked from 203.0.113.7',
            'error_lines' => ['Bearer abc.def-123', 'at C:\\Users\\Jean\\mods'],
        ]);

        $report = ProblemReport::sole();
        $this->assertSame('Kicked from [address]', $report->message);
        $this->assertSame("Bearer [hidden]\nat C:\\Users\\[user]\\mods", $report->error_lines);
    }

    public function test_control_characters_are_removed_from_the_texts(): void
    {
        $this->report(['message' => "Bro\0ken\u{202E} door", 'error_lines' => ["bo\0om\u{1b}[31m"]]);

        $report = ProblemReport::sole();
        $this->assertSame(['Broken door', 'boom[31m'], [$report->message, $report->error_lines]);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidBodies(): array
    {
        return [
            'id is not a uuid' => [['id' => 'one'], 'id'],
            'player uuid with dashes' => [['player_uuid' => '069a79f4-44e9-4726-a5be-fca90e38aaf5'], 'player_uuid'],
            'message too short' => [['message' => 'a'], 'message'],
            'message without a letter' => [['message' => '.....'], 'message'],
            'message over 500 characters' => [['message' => str_repeat('a', 501)], 'message'],
            'message is not text' => [['message' => ['a', 'b', 'c']], 'message'],
            'dimension is not an id' => [['context' => ['dimension' => '<b>nether</b>']], 'context.dimension'],
            'position out of the world' => [['context' => ['x' => 99_000_000]], 'context.x'],
            'machine state over 500 characters' => [['context' => ['machine_state' => str_repeat('a', 501)]], 'context.machine_state'],
            'version with markup' => [['context' => ['launcher_version' => '<script>']], 'context.launcher_version'],
            'more than 20 error lines' => [['error_lines' => array_fill(0, 21, 'boom')], 'error_lines'],
            'error line over 300 characters' => [['error_lines' => [str_repeat('a', 301)]], 'error_lines.0'],
            'screenshot is not base64' => [['screenshot' => 'not base64!'], 'screenshot'],
            'screenshot is a png' => [['screenshot' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='], 'screenshot'],
            'screenshot is a web page' => [['screenshot' => base64_encode('<html><script>alert(1)</script></html>')], 'screenshot'],
            'screenshot over 512 KB' => [['screenshot' => base64_encode(base64_decode(self::JPEG).str_repeat('a', 512 * 1024))], 'screenshot'],
        ];
    }

    /** @param  array<string, mixed>  $overrides */
    #[DataProvider('invalidBodies')]
    public function test_invalid_report_is_refused_and_not_stored(array $overrides, string $field): void
    {
        $this->asService('reward_service')->postJson('/api/problem-reports', $this->body($overrides))
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('problem_reports', 0);
    }

    public function test_unknown_context_fields_are_dropped(): void
    {
        $this->report(['context' => ['fps' => 60, 'ip' => '203.0.113.7']]);

        $this->assertSame(['fps' => 60], ProblemReport::sole()->context);
    }

    public function test_a_player_is_limited_to_five_reports_per_hour(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 5; $i++) {
            $this->report();
        }

        $this->asService('reward_service')->postJson('/api/problem-reports', $this->body())
            ->assertTooManyRequests()->assertHeader('Retry-After')->assertJsonPath('retry_after', 3600);

        $this->assertDatabaseCount('problem_reports', 5);
    }

    public function test_the_hourly_limit_ends_after_an_hour(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->report();
        }

        $this->travel(61)->minutes();

        $this->report();
        $this->assertDatabaseCount('problem_reports', 6);
    }

    public function test_a_player_is_limited_to_fifteen_reports_per_day(): void
    {
        config(['problem_reports.max_per_hour' => 100]);
        for ($i = 0; $i < 15; $i++) {
            $this->report();
        }

        $this->asService('reward_service')->postJson('/api/problem-reports', $this->body())->assertTooManyRequests();
    }

    public function test_limits_are_counted_per_player(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->report();
        }

        $this->report(['player_uuid' => $this->player()->uuid]);

        $this->assertDatabaseCount('problem_reports', 6);
    }

    public function test_repeating_a_stored_report_is_free(): void
    {
        $body = $this->body();
        for ($i = 0; $i < 8; $i++) {
            $this->asService('reward_service')->postJson('/api/problem-reports', $body)->assertSuccessful();
        }

        $this->assertDatabaseCount('problem_reports', 1);
    }

    public function test_deleting_an_account_deletes_its_reports(): void
    {
        $this->report();

        $this->reporter->delete();

        $this->assertDatabaseCount('problem_reports', 0);
    }
}
