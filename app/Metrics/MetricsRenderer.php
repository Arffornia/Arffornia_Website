<?php

namespace App\Metrics;

use App\Models\PendingReward;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MetricsRenderer
{
    private const HTTP_FAMILIES = [
        'arffornia_http_requests_total' => ['counter', 'HTTP requests by route group and status class.'],
        'arffornia_http_request_duration_seconds' => ['histogram', 'HTTP request duration by route group.'],
    ];

    public function render(): string
    {
        $out = [];
        $this->httpFamilies($out);
        $this->gauge($out, 'arffornia_pending_rewards', 'Rewards by status and source.', $this->rewardsByStatus());
        $this->gauge($out, 'arffornia_pending_reward_oldest_age_seconds', 'Age of the oldest reward still pending.', [['', $this->oldestPendingAge()]]);
        $this->gauge($out, 'arffornia_votes_total', 'Votes recorded by vote site.', $this->groupCount('votes', 'site', 'site'), 'counter');
        $this->gauge($out, 'arffornia_progression_events_total', 'Progression events by type.', $this->groupCount('progression_events', 'type', 'type'), 'counter');
        $this->gauge($out, 'arffornia_progression_milestones_completed_total', 'Milestones completed by players.', [['', DB::table('progression_milestones')->count()]], 'counter');
        $this->gauge($out, 'arffornia_progression_delivered_items_total', 'Items delivered to the Space Elevator.', [['', (int) DB::table('progression_deliveries')->sum('count')]], 'counter');
        $this->gauge($out, 'arffornia_users_total', 'Registered players.', [['', DB::table('users')->count()]]);
        $this->gauge($out, 'arffornia_scheduler_last_heartbeat_timestamp_seconds', 'Unix time of the last scheduler tick.', [['', (int) Cache::get(config('metrics.scheduler_heartbeat_key'), 0)]]);

        return implode("\n", $out) . "\n";
    }

    private function httpFamilies(array &$out): void
    {
        $rows = DB::table('metric_counters')->orderBy('name')->orderBy('labels')->get(['name', 'labels', 'value']);
        foreach (self::HTTP_FAMILIES as $family => [$type, $help]) {
            $out[] = "# HELP $family $help";
            $out[] = "# TYPE $family $type";
            foreach ($rows as $row) {
                if ($row->name === $family || str_starts_with($row->name, $family . '_')) {
                    $out[] = $row->name . '{' . $row->labels . '} ' . $this->number($row->value);
                }
            }
        }
    }

    /** @param list<array{0: string, 1: int|float}> $samples */
    private function gauge(array &$out, string $name, string $help, array $samples, string $type = 'gauge'): void
    {
        $out[] = "# HELP $name $help";
        $out[] = "# TYPE $name $type";
        foreach ($samples as [$labels, $value]) {
            $out[] = $name . ($labels === '' ? '' : '{' . $labels . '}') . ' ' . $this->number($value);
        }
    }

    private function rewardsByStatus(): array
    {
        return DB::table('pending_rewards')
            ->select('status', 'source', DB::raw('count(*) as total'))
            ->groupBy('status', 'source')
            ->orderBy('status')->orderBy('source')
            ->get()
            ->map(fn ($row) => ['status="' . $this->escape($row->status) . '",source="' . $this->escape((string) $row->source) . '"', $row->total])
            ->all();
    }

    private function oldestPendingAge(): int
    {
        $oldest = DB::table('pending_rewards')->where('status', PendingReward::STATUS_PENDING)->min('created_at');

        return $oldest === null ? 0 : (int) max(0, Carbon::parse($oldest)->diffInSeconds(now()));
    }

    private function groupCount(string $table, string $column, string $label): array
    {
        return DB::table($table)
            ->select($column, DB::raw('count(*) as total'))
            ->groupBy($column)
            ->orderBy($column)
            ->get()
            ->map(fn ($row) => [$label . '="' . $this->escape((string) $row->{$column}) . '"', $row->total])
            ->all();
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $value);
    }

    private function number(int|float|string $value): string
    {
        return (string) (0 + $value);
    }
}
