<?php

namespace App\Services;

use App\Achievements\BadgeService;
use App\Economy\PlayerAccess;
use App\Models\PendingReward;
use App\Models\Stage;
use App\Models\User;
use App\Paths\PathOverview;
use App\Progression\PlayerStatsService;
use App\Progression\ProgressionStateService;
use App\Progression\ProgressionVisibility;
use App\Progression\Snapshot;
use App\Rewards\RewardLabel;
use App\Wiki\WikiRepository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

/**
 * What the profile page shows of a player, already filtered for the viewer: the owner and admins see
 * everything; others see progress only when it is public and presence only when the player shows it.
 */
class ProfileService
{
    /** The game reports playtime every 5 minutes while a player is on (Arffornia_Mods PlaytimeTracker). */
    public const ONLINE_MINUTES = 7;

    public const HEATMAP_WEEKS = 26;

    private const RECENT = 5;

    private const NEXT_MILESTONES = 3;

    public function __construct(
        private readonly ProgressionStateService $states,
        private readonly ProgressionVisibility $visibility,
        private readonly RewardService $rewards,
        private readonly PathOverview $paths,
    ) {}

    /** @return array<string, mixed> */
    public function profile(User $user, ?Authenticatable $caller): array
    {
        $viewer = $caller instanceof User ? $caller : null;
        $walletVisible = PlayerAccess::canSeeOnProfile($caller, $user);
        $user->loadMissing(['team', 'activeProgression.maxStage', 'activeProgression.currentTargetedMilestone']);
        $progression = $user->activeProgression;
        $isOwner = $viewer !== null && $viewer->id === $user->id;
        $seesAll = $isOwner || ($viewer?->hasRole('admin') ?? false);
        $progressVisible = $this->visibility->canSee($progression);
        $presenceVisible = $seesAll || $user->show_online;

        $state = $progressVisible && $progression !== null ? $this->states->state($progression) : null;
        $snapshot = $state === null ? null : $this->states->snapshot();
        $lastSeen = $user->last_connexion === null ? null : Carbon::parse($user->last_connexion);

        return [
            'is_owner' => $isOwner,
            'progress_visible' => $progressVisible,
            'presence_visible' => $presenceVisible,
            'online' => $presenceVisible && $lastSeen !== null && $lastSeen->gt(now()->subMinutes(self::ONLINE_MINUTES)),
            'last_seen' => $presenceVisible ? $lastSeen : null,
            'stage' => $progressVisible ? ($state['open_stage'] ?? $progression?->maxStage?->number ?? 1) : null,
            'stage_total' => $snapshot !== null ? count($snapshot->stages) : Stage::count(),
            'objective' => $progressVisible ? $this->objective($state, $snapshot, $progression) : null,
            'streak' => $this->week($this->streakSeenBy($user, $presenceVisible)),
            'wallet_visible' => $walletVisible,
            'keys_waiting' => $walletVisible ? $this->keysWaiting($user) : null,
            'heatmap' => $progressVisible ? $this->heatmap($user, $presenceVisible) : null,
            'next' => $state === null ? [] : $this->next($state, $snapshot),
            'module' => $state === null ? null : $this->module($state),
            'path_visible' => $seesAll || $user->show_in_rankings,
            'path' => $seesAll || $user->show_in_rankings ? $this->paths->of($user, $state) : null,
            'recent' => $state === null ? [] : $this->recent($user, $progression->id, $snapshot),
        ];
    }

    /**
     * The profile page as JSON for the launcher: the same blocks with the same filtering, dates in ISO 8601 and
     * item names, icons and reward labels resolved in the request locale.
     *
     * @return array<string, mixed>
     */
    public function overview(User $user, ?Authenticatable $caller): array
    {
        $viewer = $caller instanceof User ? $caller : null;
        $profile = $this->profile($user, $caller);
        $iso = fn ($value) => $value === null ? null : Carbon::parse($value)->toIso8601String();
        $named = fn (array $item) => [...$item, 'name' => self::itemName($item['item'])];

        return [
            'name' => $user->name,
            'uuid' => $user->uuid,
            'roles' => array_map(fn (string $role) => [
                'key' => $role,
                'label' => Lang::has('profile.role.'.$role) ? __('profile.role.'.$role) : $role,
            ], array_values(array_unique(array_map(fn ($role) => strtolower(trim($role)), $user->getRoles())))),
            'team' => $user->team === null ? null : ['name' => $user->team->name],
            'joined_at' => $iso($user->created_at),
            ...($profile['wallet_visible'] ? ['money' => (int) $user->money, 'keys_waiting' => $profile['keys_waiting']] : []),
            'progress_points' => (int) $user->progress_point,
            'is_owner' => $profile['is_owner'],
            'progress_visible' => $profile['progress_visible'],
            'presence_visible' => $profile['presence_visible'],
            'online' => $profile['online'],
            'last_seen' => $iso($profile['last_seen']),
            'stage' => $profile['stage'],
            'stage_total' => $profile['stage_total'],
            'objective' => $profile['objective'],
            'streak' => [
                'day_streak' => $profile['streak']['day_streak'],
                'best_streak' => $profile['streak']['best_streak'],
                'today_claimed' => $profile['streak']['today_claimed'],
                'week' => array_map(fn (array $day) => [
                    'day' => $day['day'],
                    'date' => $day['date']->toDateString(),
                    'done' => $day['done'],
                    'today' => $day['today'],
                    ...self::dayReward($day['contents']),
                ], $profile['streak']['week']),
            ],
            'heatmap' => $profile['heatmap'],
            'module' => $profile['module'] === null ? null : [...$profile['module'], 'items' => array_map($named, $profile['module']['items'])],
            'next' => array_map(fn (array $milestone) => [
                ...$milestone,
                'icon' => $milestone['item'] === null ? null : self::iconUrl($milestone['item']),
                'items' => array_map($named, $milestone['items']),
            ], $profile['next']),
            'recent' => array_map(fn (array $event) => [
                ...$event,
                'item_name' => $event['item'] === null ? null : self::itemName($event['item']),
                'icon' => $event['item'] === null ? null : self::iconUrl($event['item']),
                'at' => $event['at']->toIso8601String(),
            ], $profile['recent']),
            'badges' => [
                ...app(BadgeService::class)->wall($user, $viewer),
                'rarity_min_eligible' => (int) config('achievements.rarity_min_eligible'),
            ],
        ];
    }

    /**
     * What a day of the streak week shows: the icon of its best reward, a short label and the full list.
     *
     * @param  list<array<string, mixed>>  $contents
     * @return array{icon: string, short: string, title: string}
     */
    public static function dayReward(array $contents): array
    {
        $keys = collect($contents)->where('type', 'key');
        $bonus = $keys->firstWhere('crate', '!=', 'arffornia:streak');
        $boxes = collect($contents)->where('type', 'lucky_box')->sum('count');

        return [
            'icon' => match (true) {
                $bonus !== null && $bonus['crate'] === 'arffornia:vote' => 'vkey',
                $bonus !== null => 'lkey',
                $keys->isNotEmpty() => 'key',
                default => 'crate',
            },
            'short' => match (true) {
                $bonus !== null => __('profile.week.bonus_key', ['crate' => RewardLabel::crateName($bonus['crate'])]),
                $keys->isNotEmpty() => trans_choice('profile.week.keys', $keys->sum('count')),
                $boxes > 0 => trans_choice('profile.week.boxes', $boxes),
                default => RewardLabel::of($contents[0] ?? ['type' => 'perk']),
            },
            'title' => collect($contents)->map(fn ($entry) => RewardLabel::of($entry))->implode(', '),
        ];
    }

    /** The 128 px item icon the site serves; ids without a namespace are vanilla. */
    public static function iconUrl(string $item): string
    {
        $id = str_contains($item, ':') ? $item : 'minecraft:'.$item;

        return url('/icons/128/'.implode('/', array_map('rawurlencode', explode('/', str_replace(':', '/', $id)))).'.png');
    }

    /** The targeted milestone as the published tree names it; a target outside that tree is no objective. */
    private function objective(?array $state, ?Snapshot $snapshot, $progression): ?string
    {
        if ($state === null) {
            return $progression?->currentTargetedMilestone?->localized('name');
        }
        $milestone = $state['target'] === null ? null : ($snapshot->milestones[$state['target']] ?? null);

        return $milestone === null ? null : PlayerStatsService::localized($milestone['title'] ?? null) ?? $state['target'];
    }

    /**
     * Today's claim says the player was on today: whoever may not see the presence gets the calendar as it was before it.
     *
     * @return array<string, mixed>
     */
    private function streakSeenBy(User $user, bool $presenceVisible): array
    {
        $calendar = $this->rewards->streakCalendar($user);
        if ($presenceVisible || ! $calendar['today_claimed']) {
            return $calendar;
        }

        return [...$calendar, 'day_streak' => $calendar['day_streak'] - 1, 'today_claimed' => false];
    }

    /**
     * The streak calendar of RewardService with the real date of each day: past days are the ones already
     * claimed (or missed today), so day N of the streak is today shifted by N minus today's day.
     *
     * @param  array<string, mixed>  $calendar
     * @return array<string, mixed>
     */
    private function week(array $calendar): array
    {
        $today = Carbon::now((string) config('rewards.streak.timezone'))->startOfDay();
        $current = $calendar['today_claimed'] ? $calendar['day_streak'] : $calendar['day_streak'] + 1;
        foreach ($calendar['week'] as &$day) {
            $day['date'] = $today->copy()->addDays($day['day'] - $current);
            $day['done'] = $day['day'] <= $calendar['day_streak'];
            $day['today'] = $day['day'] === $current;
        }

        return $calendar;
    }

    /** Crate keys bought, voted or earned that wait for the player in game. */
    private function keysWaiting(User $user): int
    {
        $keys = 0;
        PendingReward::query()->where('user_id', $user->id)->where('status', PendingReward::STATUS_PENDING)
            ->whereNotNull('contents')->pluck('contents')
            ->each(function ($contents) use (&$keys) {
                foreach ((array) $contents as $entry) {
                    $keys += ($entry['type'] ?? null) === 'key' ? (int) $entry['count'] : 0;
                }
            });

        return $keys;
    }

    /**
     * Playtime of the last 26 weeks as Monday-first columns. Levels: 0 none, 1 under 30 min, 2 under 2 h, 3 more;
     * days after today are null. Playtime days are UTC days (the game reports them so). Today stays blank
     * when the player hides their presence, since it would say they are playing now.
     *
     * @return array{weeks: list<list<?array{date: string, level: int, minutes: int}>>, days_played: int}
     */
    private function heatmap(User $user, bool $presenceVisible): array
    {
        $today = Carbon::today('UTC');
        $from = $today->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(self::HEATMAP_WEEKS - 1);
        $seconds = DB::table('player_playtime')->where('user_id', $user->id)
            ->where('day', '>=', $from->toDateString())->where('day', '<=', $today->toDateString())
            ->pluck('seconds', 'day')->mapWithKeys(fn ($total, $day) => [substr((string) $day, 0, 10) => (int) $total]);

        $weeks = [];
        $played = 0;
        for ($week = 0; $week < self::HEATMAP_WEEKS; $week++) {
            $column = [];
            for ($weekday = 0; $weekday < 7; $weekday++) {
                $date = $from->copy()->addDays($week * 7 + $weekday);
                if ($date->gt($today)) {
                    $column[] = null;

                    continue;
                }
                $total = $date->eq($today) && ! $presenceVisible ? 0 : ($seconds[$date->toDateString()] ?? 0);
                $played += $total > 0 ? 1 : 0;
                $column[] = [
                    'date' => $date->toDateString(),
                    'minutes' => intdiv($total, 60),
                    'level' => match (true) {
                        $total === 0 => 0, $total < 1800 => 1, $total < 7200 => 2, default => 3
                    },
                ];
            }
            $weeks[] = $column;
        }

        return ['weeks' => $weeks, 'days_played' => $played];
    }

    /**
     * The targeted milestone first, then the other available ones.
     *
     * @param  array<string, mixed>  $state
     * @return list<array{key: string, title: string, stage: int, item: ?string, items: list<array{item: string, count: int}>, targeted: bool}>
     */
    private function next(array $state, Snapshot $snapshot): array
    {
        $keys = $state['next'];
        if ($state['target'] !== null && in_array($state['target'], $keys, true)) {
            $keys = [$state['target'], ...array_values(array_diff($keys, [$state['target']]))];
        }

        return array_map(function (string $key) use ($snapshot, $state) {
            $milestone = $snapshot->milestones[$key];
            $items = array_values(array_filter(array_map(
                fn ($entry) => is_array($entry) ? ['item' => (string) ($entry['item'] ?? ''), 'count' => (int) ($entry['count'] ?? 1)] : null,
                $milestone['validation']['items'] ?? [],
            )));

            return [
                'key' => $key,
                'title' => PlayerStatsService::localized($milestone['title'] ?? null) ?? $key,
                'stage' => (int) $milestone['stage'],
                'item' => PlayerStatsService::iconItem($milestone),
                'items' => $items,
                'targeted' => $key === $state['target'],
            ];
        }, array_slice($keys, 0, self::NEXT_MILESTONES));
    }

    /**
     * Space Elevator delivery of the open stage, the one real progress count between milestones.
     *
     * @param  array<string, mixed>  $state
     * @return array{stage: int, delivered: int, required: int, items: list<array{item: string, count: int, delivered: int}>}|null
     */
    private function module(array $state): ?array
    {
        $stage = collect($state['stages'])->firstWhere('number', $state['open_stage']);
        if ($stage === null || $stage['module'] === [] || $stage['module_done']) {
            return null;
        }

        return [
            'stage' => $stage['number'],
            'delivered' => array_sum(array_column($stage['module'], 'delivered')),
            'required' => array_sum(array_column($stage['module'], 'count')),
            'items' => $stage['module'],
        ];
    }

    /**
     * The player's own deliveries and completions, and the stages their progression opened, newest first.
     *
     * @return list<array{type: string, title: ?string, item: ?string, count: ?int, stage: ?int, at: Carbon}>
     */
    private function recent(User $user, int $progressionId, Snapshot $snapshot): array
    {
        return DB::table('progression_events')->where('progression_id', $progressionId)
            ->where(fn ($query) => $query->where('type', ProgressionStateService::EVENT_STAGE)
                ->orWhere(fn ($own) => $own->whereIn('type', [ProgressionStateService::EVENT_MILESTONE, ProgressionStateService::EVENT_MODULE])->where('actor', $user->uuid)))
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(self::RECENT * 2)->get()
            ->map(function ($event) use ($snapshot) {
                $payload = json_decode((string) $event->payload, true) ?: [];
                if ($payload['noop'] ?? false) {
                    return null;
                }
                $milestone = $event->milestone_key === null ? null : ($snapshot->milestones[$event->milestone_key] ?? null);

                return [
                    'type' => $event->type,
                    'title' => $milestone === null ? null : PlayerStatsService::localized($milestone['title'] ?? null),
                    'item' => $payload['item'] ?? ($milestone === null ? null : PlayerStatsService::iconItem($milestone)),
                    'count' => isset($payload['count']) ? (int) $payload['count'] : null,
                    'stage' => $event->stage_number === null ? null : (int) $event->stage_number,
                    'at' => Carbon::parse($event->occurred_at),
                ];
            })
            ->filter(fn ($row) => $row !== null && ($row['type'] !== ProgressionStateService::EVENT_MILESTONE || $row['title'] !== null))
            ->take(self::RECENT)->values()->all();
    }

    /** Item names as the in-game guide has them, else the registry path made readable. */
    public static function itemName(string $itemId): string
    {
        static $repository;
        $repository ??= WikiRepository::fromConfig();

        return $repository->itemName($itemId, app()->getLocale());
    }
}
