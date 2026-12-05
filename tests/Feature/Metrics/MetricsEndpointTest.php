<?php

namespace Tests\Feature\Metrics;

use App\Metrics\HttpMetrics;
use App\Models\PendingReward;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MetricsEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const LISTENER = ['METRICS_LISTENER' => '1'];

    public function test_metrics_endpoint_is_not_found_outside_the_internal_listener(): void
    {
        $this->get('/_internal/metrics')->assertNotFound();
    }

    public function test_metrics_endpoint_ignores_a_forged_listener_header(): void
    {
        $this->get('/_internal/metrics', ['METRICS_LISTENER' => '1'])->assertNotFound();
    }

    public function test_metrics_endpoint_serves_prometheus_text_on_the_internal_listener(): void
    {
        $response = $this->call('GET', '/_internal/metrics', [], [], [], self::LISTENER);

        $response->assertOk();
        $this->assertStringContainsString('text/plain', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('# TYPE arffornia_http_request_duration_seconds histogram', $response->getContent());
    }

    public function test_requests_are_counted_by_route_group_and_status_class(): void
    {
        $this->getJson('/api/rewards/pending')->assertUnauthorized();

        $body = $this->scrape();

        $this->assertStringContainsString('arffornia_http_requests_total{group="rewards",status_class="4xx"} 1', $body);
    }

    public function test_unknown_routes_share_one_unmatched_series(): void
    {
        $this->get('/no-such-page-1');
        $this->get('/no-such-page-2');

        $this->assertStringContainsString('arffornia_http_requests_total{group="unmatched",status_class="4xx"} 2', $this->scrape());
    }

    public function test_scraping_the_metrics_endpoint_is_not_counted(): void
    {
        $this->scrape();

        $this->assertSame(0, DB::table('metric_counters')->count());
    }

    public function test_latency_buckets_are_cumulative(): void
    {
        HttpMetrics::record('web', 200, 0.2);

        $body = $this->scrape();

        $this->assertStringNotContainsString('le="0.1"} 1', $body);
        $this->assertStringContainsString('arffornia_http_request_duration_seconds_bucket{group="web",le="0.25"} 1', $body);
        $this->assertStringContainsString('arffornia_http_request_duration_seconds_bucket{group="web",le="+Inf"} 1', $body);
    }

    public function test_pending_rewards_are_exposed_by_status_and_source(): void
    {
        $player = User::factory()->create(['stage_id' => Stage::factory()->create()->id]);
        PendingReward::create([
            'user_id' => $player->id,
            'contents' => [['type' => 'item', 'item' => 'minecraft:diamond', 'count' => 1]],
            'status' => PendingReward::STATUS_PENDING,
            'source' => PendingReward::SOURCE_VOTE,
        ]);

        $this->assertStringContainsString('arffornia_pending_rewards{status="pending",source="vote"} 1', $this->scrape());
    }

    public function test_scheduler_heartbeat_is_exposed(): void
    {
        Cache::forever(config('metrics.scheduler_heartbeat_key'), 1700000000);

        $this->assertStringContainsString('arffornia_scheduler_last_heartbeat_timestamp_seconds 1700000000', $this->scrape());
    }

    public function test_a_failing_metrics_write_does_not_break_the_request(): void
    {
        DB::statement('drop table metric_counters');

        $this->get('/no-such-page')->assertNotFound();
    }

    private function scrape(): string
    {
        return $this->call('GET', '/_internal/metrics', [], [], [], self::LISTENER)->getContent();
    }
}
