<?php

namespace App\Repositories;

use App\Models\Milestone;
use App\Models\News;
use App\Models\Progression;
use App\Models\ProgressionGraph;
use App\Models\Stage;
use App\Models\User;
use App\Progression\ProgressionStateService;
use App\Progression\Snapshot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Queries of the home page. Every ranking leaves out players who turned off "appear in rankings". */
class HomeRepository
{
    /** @return array{stages: int, milestones: int, graphs: int} the published tree, else the draft tables */
    public function progressionCounts(?Snapshot $snapshot): array
    {
        if ($snapshot !== null) {
            return [
                'stages' => count($snapshot->stages),
                'milestones' => count($snapshot->milestones),
                'graphs' => count(array_unique(array_column($snapshot->milestones, 'graph'))),
            ];
        }

        return [
            'stages' => Stage::count(),
            'milestones' => Milestone::count(),
            'graphs' => ProgressionGraph::count(),
        ];
    }

    /** @return Collection<int, News> */
    public function latestNews(int $limit): Collection
    {
        return News::forPack()->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get();
    }

    /** @return Collection<int, array{user: User, value: int}> */
    public function topByColumn(string $column, int $limit): Collection
    {
        return $this->ranked()->where($column, '>', 0)->orderByDesc($column)->orderBy('name')->limit($limit)->get()
            ->map(fn (User $user) => ['user' => $user, 'value' => (int) $user->{$column}]);
    }

    /** Milestones of the published tree each player completed themselves (completed_by), not their team's total. */
    public function topByMilestones(int $limit, ?Snapshot $snapshot): Collection
    {
        if ($snapshot === null) {
            return collect();
        }
        $counts = DB::table('progression_milestones')->whereIn('milestone_key', array_keys($snapshot->milestones))->whereNotNull('completed_by')
            ->whereNotIn('progression_id', Progression::unusedIds())
            ->select('completed_by', DB::raw('count(*) as completed'))->groupBy('completed_by')
            ->pluck('completed', 'completed_by');

        return $this->topByCounts($counts->map(fn ($count) => (int) $count)->all(), $limit);
    }

    /** Items each player delivered to the Space Elevator, from the delivery events they sent. */
    public function topByDeliveries(int $limit): Collection
    {
        $count = 'cast('.DB::getQueryGrammar()->wrap('payload->count').' as bigint)';
        $counts = DB::table('progression_events')->where('type', ProgressionStateService::EVENT_MODULE)->whereNotNull('actor')
            ->whereNotIn('progression_id', Progression::unusedIds())
            ->select('actor', DB::raw("sum({$count}) as delivered"))->groupBy('actor')
            ->havingRaw("sum({$count}) > 0")
            ->pluck('delivered', 'actor');

        return $this->topByCounts($counts->map(fn ($delivered) => (int) $delivered)->all(), $limit);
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
