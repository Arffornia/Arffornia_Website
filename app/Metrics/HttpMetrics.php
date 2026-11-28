<?php

namespace App\Metrics;

use Illuminate\Support\Facades\DB;

class HttpMetrics
{
    public static function groupFor(?string $routeUri): string
    {
        if ($routeUri === null) {
            return 'unmatched';
        }

        return match (true) {
            str_starts_with($routeUri, 'api/rewards'),
            str_contains($routeUri, '/rewards') => 'rewards',
            str_starts_with($routeUri, 'api/vote'),
            str_starts_with($routeUri, 'vote') => 'votes',
            str_starts_with($routeUri, 'api/progression'),
            str_starts_with($routeUri, 'api/stages'),
            str_starts_with($routeUri, 'api/milestones'),
            str_starts_with($routeUri, 'api/embed'),
            str_starts_with($routeUri, 'api/stats'),
            str_starts_with($routeUri, 'progression'),
            str_starts_with($routeUri, 'stages') => 'progression',
            str_starts_with($routeUri, 'api/auth'),
            str_starts_with($routeUri, 'auth'),
            str_starts_with($routeUri, 'login'),
            str_starts_with($routeUri, 'logout') => 'auth',
            str_starts_with($routeUri, 'shop'),
            str_starts_with($routeUri, 'api/shop') => 'shop',
            str_starts_with($routeUri, 'admin') => 'admin',
            str_starts_with($routeUri, 'api/') => 'api',
            default => 'web',
        };
    }

    public static function record(string $group, int $status, float $seconds): void
    {
        $statusClass = intdiv($status, 100) . 'xx';
        $rows = [
            self::row('arffornia_http_requests_total', "group=\"$group\",status_class=\"$statusClass\"", 1),
            self::row('arffornia_http_request_duration_seconds_sum', "group=\"$group\"", $seconds),
            self::row('arffornia_http_request_duration_seconds_count', "group=\"$group\"", 1),
            self::row('arffornia_http_request_duration_seconds_bucket', "group=\"$group\",le=\"+Inf\"", 1),
        ];
        foreach (config('metrics.latency_buckets') as $bound) {
            if ($seconds <= $bound) {
                $rows[] = self::row('arffornia_http_request_duration_seconds_bucket', "group=\"$group\",le=\"$bound\"", 1);
            }
        }

        usort($rows, fn (array $a, array $b) => [$a['name'], $a['labels']] <=> [$b['name'], $b['labels']]);

        DB::table('metric_counters')->upsert(
            $rows,
            ['name', 'labels'],
            ['value' => DB::raw('metric_counters.value + excluded.value')],
        );
    }

    private static function row(string $name, string $labels, float|int $value): array
    {
        return ['name' => $name, 'labels' => $labels, 'value' => $value];
    }
}
