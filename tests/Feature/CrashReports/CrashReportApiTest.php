<?php

namespace Tests\Feature\CrashReports;

use App\Models\CrashReport;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CrashReportApiTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK = 'https://discord.test/api/webhooks/1/secret';

    private const CRASH = <<<'TXT'
        ---- Minecraft Crash Report ----
        // Who set us up the TNT?

        Time: 2026-11-30 21:00:00
        Description: Manually triggered debug crash

        java.lang.Throwable: Manually triggered debug crash
        	at net.minecraft.client.KeyboardHandler.tick(KeyboardHandler.java:568)
        TXT;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
        $this->player = User::factory()->create(['name' => 'Steve']);
        config(['services.discord.crash_webhook' => self::WEBHOOK]);
        Http::preventStrayRequests();
    }

    /** @return array<string, mixed> */
    private function body(array $overrides = []): array
    {
        return array_merge([
            'environment' => 'staging',
            'launcher_version' => '5.2.0-beta.7',
            'exit_code' => 1,
            'comment' => 'Crashed when I opened the quest book',
            'crash_report' => self::CRASH,
            'latest_log' => "[21:00:00] [Render thread/INFO]: Starting\n[21:00:01] [Render thread/ERROR]: boom",
        ], $overrides);
    }

    public function test_anonymous_request_is_rejected(): void
    {
        $this->postJson('/api/crash-reports', $this->body())->assertUnauthorized();

        $this->assertDatabaseCount('crash_reports', 0);
    }

    public function test_player_report_is_stored_with_its_first_exception(): void
    {
        Http::fake([self::WEBHOOK => Http::response(null, 204)]);
        Sanctum::actingAs($this->player, ['user']);

        $id = $this->postJson('/api/crash-reports', $this->body())->assertCreated()->json('id');

        $report = CrashReport::findOrFail($id);
        $this->assertSame(
            [$this->player->id, 'staging', '5.2.0-beta.7', 1, 'Crashed when I opened the quest book', 'java.lang.Throwable: Manually triggered debug crash'],
            [$report->user_id, $report->environment, $report->launcher_version, $report->exit_code, $report->comment, $report->first_exception],
        );
    }

    public function test_report_is_posted_to_discord_as_one_embed_without_mentions(): void
    {
        Http::fake([self::WEBHOOK => Http::response(null, 204)]);
        Sanctum::actingAs($this->player, ['user']);

        $id = $this->postJson('/api/crash-reports', $this->body(['comment' => '@everyone help']))->assertCreated()->json('id');

        Http::assertSent(function (HttpRequest $request) use ($id) {
            $embed = $request['embeds'][0];
            $fields = collect($embed['fields'])->pluck('value', 'name');

            return $request->url() === self::WEBHOOK
                && $request['allowed_mentions'] === ['parse' => []]
                && count($request['embeds']) === 1
                && $embed['url'] === route('admin.crash-reports.show', $id)
                && $fields['Player'] === 'Steve'
                && $fields['Launcher'] === '`5.2.0-beta.7`'
                && $fields['Environment'] === 'testing / staging'
                && $fields['Exception'] === '`java.lang.Throwable: Manually triggered debug crash`'
                && $fields['Comment'] === "```\n@everyone help\n```";
        });
        $this->assertNotNull(CrashReport::findOrFail($id)->notified_at);
    }

    public function test_player_text_reaches_discord_as_plain_text(): void
    {
        Http::fake([self::WEBHOOK => Http::response(null, 204)]);
        Sanctum::actingAs($this->player, ['user']);

        $this->postJson('/api/crash-reports', $this->body([
            'launcher_version' => "5.2`\n[a](https://b.test)",
            'comment' => "first ``` line\n\n[text](https://example.test) **bold**",
        ]))->assertCreated();

        Http::assertSent(function (HttpRequest $request) {
            $fields = collect($request['embeds'][0]['fields'])->pluck('value', 'name');

            return $fields['Launcher'] === "`5.2' [a](https://b.test)`"
                && $fields['Comment'] === "```\nfirst ''' line\n\n[text](https://example.test) **bold**\n```";
        });
    }

    public function test_the_longest_comment_fits_a_discord_field(): void
    {
        Http::fake([self::WEBHOOK => Http::response(null, 204)]);
        Sanctum::actingAs($this->player, ['user']);

        $this->postJson('/api/crash-reports', $this->body(['comment' => str_repeat('a', 2000)]))->assertCreated();

        Http::assertSent(fn (HttpRequest $request) => mb_strlen(collect($request['embeds'][0]['fields'])->pluck('value', 'name')['Comment']) <= 1024);
    }

    public function test_report_is_stored_without_discord_call_when_the_webhook_is_not_configured(): void
    {
        config(['services.discord.crash_webhook' => '']);
        Http::fake();
        Sanctum::actingAs($this->player, ['user']);

        $this->postJson('/api/crash-reports', $this->body())->assertCreated();

        Http::assertNothingSent();
        $this->assertNull(CrashReport::sole()->notified_at);
    }

    public function test_discord_failure_still_answers_created_and_keeps_the_report(): void
    {
        Http::fake([self::WEBHOOK => Http::response('rate limited', 429)]);
        Sanctum::actingAs($this->player, ['user']);

        $this->postJson('/api/crash-reports', $this->body())->assertCreated();

        $this->assertNull(CrashReport::sole()->notified_at);
    }

    public function test_discord_connection_error_still_answers_created(): void
    {
        Http::fake(fn () => throw new ConnectionException('no route to '.self::WEBHOOK));
        Sanctum::actingAs($this->player, ['user']);

        $this->postJson('/api/crash-reports', $this->body())->assertCreated();

        $this->assertDatabaseCount('crash_reports', 1);
    }

    public function test_exception_falls_back_to_the_log_when_there_is_no_crash_file(): void
    {
        Http::fake();
        Sanctum::actingAs($this->player, ['user']);

        $this->postJson('/api/crash-reports', $this->body([
            'exit_code' => -1073741819,
            'crash_report' => null,
            'latest_log' => "[INFO] ok\n[ERROR] java.lang.OutOfMemoryError: Java heap space\n\tat foo.Bar.baz(Bar.java:1)",
        ]))->assertCreated();

        $this->assertSame('java.lang.OutOfMemoryError: Java heap space', CrashReport::sole()->first_exception);
    }

    public function test_nul_bytes_are_dropped_from_the_texts(): void
    {
        Http::fake();
        Sanctum::actingAs($this->player, ['user']);

        $this->postJson('/api/crash-reports', $this->body(['latest_log' => "line one\0\0line two"]))->assertCreated();

        $this->assertSame('line oneline two', CrashReport::sole()->latest_log);
    }

    public function test_windows_unsigned_exit_codes_are_accepted(): void
    {
        Http::fake();
        Sanctum::actingAs($this->player, ['user']);

        $this->postJson('/api/crash-reports', $this->body(['exit_code' => 3221225477]))->assertCreated();

        $this->assertSame(3221225477, CrashReport::sole()->exit_code);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidBodies(): array
    {
        return [
            'unknown environment' => [['environment' => 'moon'], 'environment'],
            'missing environment' => [['environment' => null], 'environment'],
            'neither crash file nor log' => [['crash_report' => null, 'latest_log' => null], 'crash_report'],
            'crash file over 1 MB' => [['crash_report' => str_repeat('a', 1_048_577)], 'crash_report'],
            'log over 1 MB' => [['latest_log' => str_repeat('a', 1_048_577)], 'latest_log'],
            'comment over 2000 characters' => [['comment' => str_repeat('a', 2001)], 'comment'],
            'non numeric exit code' => [['exit_code' => 'boom'], 'exit_code'],
            'launcher version over 64 characters' => [['launcher_version' => str_repeat('1', 65)], 'launcher_version'],
        ];
    }

    #[DataProvider('invalidBodies')]
    public function test_invalid_report_is_refused_and_not_stored(array $overrides, string $field): void
    {
        Http::fake();
        Sanctum::actingAs($this->player, ['user']);

        $this->postJson('/api/crash-reports', $this->body($overrides))->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('crash_reports', 0);
    }

    public function test_player_is_limited_to_five_reports_per_hour(): void
    {
        Http::fake();
        Sanctum::actingAs($this->player, ['user']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/crash-reports', $this->body())->assertCreated();
        }
        $this->postJson('/api/crash-reports', $this->body())->assertTooManyRequests();

        $this->assertDatabaseCount('crash_reports', 5);
    }

    public function test_rate_limit_is_counted_per_player(): void
    {
        Http::fake();
        Sanctum::actingAs($this->player, ['user']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/crash-reports', $this->body());
        }

        Sanctum::actingAs(User::factory()->create(), ['user']);

        $this->postJson('/api/crash-reports', $this->body())->assertCreated();
    }
}
