<?php

namespace App\Services;

use App\Achievements\BadgeService;
use App\Models\News;
use App\Mods\ModCatalog;
use App\Progression\ProgressionStateService;
use App\Progression\Snapshot;
use App\Repositories\HomeRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class HomeService
{
    public const RANKINGS_CACHE_KEY = 'home:rankings:v4';

    public function __construct(
        private HomeRepository $repository,
        private ModCatalog $mods,
        private MinecraftStatusService $minecraft,
        private ProgressionStateService $states,
        private BadgeService $badges,
    ) {}

    /** @return array{mods: int, stages: int, milestones: int, graphs: int, online: ?int, season: int} */
    public function stats(): array
    {
        return [
            'mods' => $this->mods->packCount(),
            ...$this->repository->progressionCounts($this->states->snapshot()),
            'online' => $this->minecraft->onlineCount(),
            'season' => config('site.season'),
        ];
    }

    /** @return list<array{number: int, milestones: int, first: list<string>}> the published stages in order, each with its first milestones */
    public function stages(): array
    {
        $snapshot = $this->states->snapshot();
        if ($snapshot === null) {
            return [];
        }

        return array_map(function (int $number) use ($snapshot) {
            $keys = $snapshot->milestonesByStage[$number] ?? [];
            $title = fn (string $key) => $snapshot->milestones[$key]['title'][app()->getLocale()] ?? $snapshot->milestones[$key]['title']['en'] ?? null;

            return ['number' => $number, 'milestones' => count($keys), 'first' => array_values(array_filter(array_map($title, array_slice($keys, 0, 3))))];
        }, array_keys($snapshot->stages));
    }

    /** @return list<array{title: string, excerpt: string, date: Carbon, url: string, image: string}> */
    public function news(int $limit): array
    {
        return $this->repository->latestNews($limit)->map(fn (News $news) => [
            'title' => $news->localized('title'),
            'excerpt' => Str::limit(trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $news->localized('content'))))), 180),
            'date' => $news->created_at,
            'url' => url('/news/'.$news->id),
            'image' => asset($news->imgUrl),
        ])->all();
    }

    public function featuredMods(): array
    {
        return $this->mods->featured();
    }

    /**
     * The podium boards and the streak list, cached for five minutes; UserController forgets the cache when a
     * player changes "appear in rankings". A new publish recomputes them at once: the milestone board counts the
     * published tree, as the stats page does.
     *
     * @return array{boards: list<array{key: string, entries: list<array{name: string, uuid: ?string, team: ?string, value: int}>}>, streaks: list<array{name: string, uuid: ?string, team: ?string, value: int}>}
     */
    public function rankings(): array
    {
        $snapshot = $this->states->snapshot();
        $version = $snapshot?->version;
        $cached = Cache::get(self::RANKINGS_CACHE_KEY);
        if (is_array($cached) && array_key_exists('snapshot', $cached) && $cached['snapshot'] === $version) {
            return $cached['rankings'];
        }
        $rankings = $this->computeRankings($snapshot);
        Cache::put(self::RANKINGS_CACHE_KEY, ['snapshot' => $version, 'rankings' => $rankings], 300);

        return $rankings;
    }

    private function computeRankings(?Snapshot $snapshot): array
    {
        $plain = fn ($rows) => $rows->map(fn (array $row) => [
            'name' => $row['user']->name,
            'uuid' => $row['user']->uuid,
            'team' => $row['user']->team?->name,
            'value' => $row['value'],
        ])->values()->all();

        return [
            'boards' => [
                ['key' => 'milestones', 'entries' => $plain($this->repository->topByMilestones(3, $snapshot))],
                ['key' => 'score', 'entries' => $plain($this->repository->topByColumn('progress_point', 3))],
                ['key' => 'streak', 'entries' => $plain($this->repository->topByColumn('best_streak', 3))],
                ['key' => 'deliveries', 'entries' => $plain($this->repository->topByDeliveries(3))],
                ['key' => 'achievements', 'entries' => $this->achievementEntries()],
            ],
            'streaks' => $plain($this->repository->topByColumn('day_streak', 5)),
        ];
    }

    /**
     * Top three by achievement score (spec 024 D2), public walls of players who appear in rankings, each with the
     * icons of their showcase. Ties go to whoever reached the score first.
     *
     * @return list<array{name: string, uuid: ?string, team: ?string, value: int, badges: list<array{icon: string, name: array{en: string, fr: string}, tier: string}>}>
     */
    private function achievementEntries(): array
    {
        return $this->badges->scoreboard(3)->map(fn (array $row) => [
            'name' => $row['user']->name,
            'uuid' => $row['user']->uuid,
            'team' => $row['user']->team?->name,
            'value' => $row['score'],
            // the rankings cache is shared by both languages: keep both names
            'badges' => array_map(fn (array $en, array $fr) => ['icon' => $en['icon'], 'name' => ['en' => $en['name'], 'fr' => $fr['name']], 'tier' => $en['tier']],
                $this->badges->showcase($row['user'], locale: 'en'), $this->badges->showcase($row['user'], locale: 'fr')),
        ])->values()->all();
    }
}
