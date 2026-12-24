<?php

namespace Tests\Feature\ProblemReports;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class CopyProblemReportToGitHubTest extends ProblemReportTestCase
{
    private const REPOSITORY = 'https://api.github.com/repos/Acme/private-notes';

    private function turnOn(): void
    {
        config(['problem_reports.github' => ['repository' => 'Acme/private-notes', 'token' => 'test-token']]);
    }

    private function fakeRepository(bool $private): void
    {
        Http::fake([
            self::REPOSITORY => Http::response(['private' => $private]),
            self::REPOSITORY.'/issues' => Http::response(['number' => 1], 201),
        ]);
    }

    public function test_nothing_is_sent_by_default(): void
    {
        Http::fake();

        $this->report();

        Http::assertNothingSent();
    }

    public function test_a_copy_is_opened_as_an_issue_when_turned_on(): void
    {
        $this->turnOn();
        $this->fakeRepository(private: true);

        $number = $this->report();

        Http::assertSent(fn (Request $request) => $request->url() === self::REPOSITORY.'/issues'
            && $request['title'] === "Problem report #{$number}"
            && str_contains($request['body'], 'target_block: arffornia:smelter')
            && str_contains($request['body'], route('admin.problem-reports.show', $number)));
    }

    public function test_the_copy_holds_no_player_identity_position_or_error_line(): void
    {
        $this->turnOn();
        $this->fakeRepository(private: true);

        $this->report();

        $body = Http::recorded(fn (Request $request) => $request->method() === 'POST')->first()[0]['body'];
        foreach (['Steve', $this->reporter->uuid, '-310', 'boom'] as $personal) {
            $this->assertStringNotContainsString($personal, $body);
        }
    }

    public function test_player_text_stays_in_a_code_block(): void
    {
        $this->turnOn();
        $this->fakeRepository(private: true);

        $this->report(['message' => "@everyone\n```\nfixes #1"]);

        $body = Http::recorded(fn (Request $request) => $request->method() === 'POST')->first()[0]['body'];
        $this->assertStringContainsString("\n    @everyone\n    ```\n    fixes #1\n", $body);
    }

    public function test_a_public_repository_never_receives_a_copy(): void
    {
        $this->turnOn();
        $this->fakeRepository(private: false);

        $this->report();

        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
    }

    public function test_a_github_failure_keeps_the_report(): void
    {
        $this->turnOn();
        Http::fake(fn () => throw new ConnectionException('no route'));

        $this->report();

        $this->assertDatabaseCount('problem_reports', 1);
    }
}
