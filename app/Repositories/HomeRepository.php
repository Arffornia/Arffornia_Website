<?php

namespace App\Repositories;

use App\Models\Milestone;
use App\Models\News;
use App\Models\ProgressionGraph;
use App\Models\Stage;
use App\Models\User;
use App\Progression\ProgressionStateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Queries of the home page. Every ranking leaves out players who turned off "appear in rankings". */
class HomeRepository
{
    /** @return array{stages: int, milestones: int, graphs: int} */
    public function progressionCounts(): array
    {
        return [
            'stages' => Stage::count(),
            'milestones' => Milestone::count(),
            'graphs' => ProgressionGraph::count(),
        ];
    }

    /** @return Collection<int, News> */
    public function latestNews(int $limit): Collection
    {
        return News::orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get();
    }

    /** @return Collection<int, array{user: User, value: int}> */
    public function topByColumn(string $column, int $limit): Collection
    {
        return $this->ranked()->where($column, '>', 0)->orderByDesc($column)->orderBy('name')->limit($limit)->get()
            ->map(fn (User $user) => ['user' => $user, 'value' => (int) $user->{$column}]);
    }

    /** Milestones each player completed themselves (completed_by), not their team's total. */
    public function topByMilestones(int $limit): Collection
    {
        $counts = DB::table('progression_milestones')->whereNotNull('completed_by')
            ->select('completed_by', DB::raw('count(*) as completed'))->groupBy('completed_by')
            ->pluck('completed', 'completed_by');

        return $this->topByCounts($counts->map(fn ($count) => (int) $count)->all(), $limit);
    }

    /** Items each player delivered to the Space Elevator, from the delivery events they sent. */
    public function topByDeliveries(int $limit): Collection
    {
        $counts = [];
        DB::table('progression_events')->where('type', ProgressionStateService::EVENT_MODULE)->whereNotNull('actor')
            ->select(['id', 'actor', 'payload'])->orderBy('id')
            ->chunkById(1000, function (Collection $events) use (&$counts) {
                foreach ($events as $event) {
                    $count = (int) (json_decode((string) $event->payload, true)['count'] ?? 0);
                    $counts[$event->actor] = ($counts[$event->actor] ?? 0) + $count;
                }
            });

        return $this->topByCounts(array_filter($counts), $limit);
    }

    /** @param array<string, int> $countsByUuid */
    private function topByCounts(array $countsByUuid, int $limit): Collection
    {
        if ($countsByUuid === []) {
            return collect();
        }
        $users = $this->ranked()->whereIn('uuid', array_keys($countsByUuid))->get();

        return $users->map(fn (User $user) => ['user' => $user, 'value' => $countsByUuid[$user->uuid]])
            ->sortBy([['value', 'desc'], fn ($a, $b) => strcmp($a['user']->name, $b['user']->name)])
            ->take($limit)->values();
    }

    /** @return Builder<User> */
    private function ranked(): Builder
    {
        return User::query()->where('show_in_rankings', true)->with('team');
    }
}
