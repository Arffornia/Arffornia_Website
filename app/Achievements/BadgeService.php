<?php

namespace App\Achievements;

use App\Models\User;
use App\Models\UserAchievement;
use App\Progression\ProgressionStateService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the website shows of achievements (spec 024): badge cards, the wall and showcase of a profile, the
 * catalogue, a badge page and the scoreboard. Private walls (users.show_badges false) show only to their owner and
 * admins, and are left out of badge pages, the scoreboard and the podium; their unlocks still count in rarity.
 */
class BadgeService
{
    public const CATEGORIES = ['tutorial', 'progression', 'factory', 'adventure', 'team', 'community', 'fun', 'event'];

    private const TIER_RANK = ['bronze' => 1, 'silver' => 2, 'gold' => 3, 'diamond' => 4];

    public function __construct(
        private readonly AchievementCatalogue $catalogue,
        private readonly RarityService $rarity,
        private readonly ScoreService $scores,
        private readonly ProgressionStateService $states,
    ) {}

    /** A badge for opening a stage the published progression does not have: nobody can earn it. */
    private function needsMissingStage(AchievementDocument $doc): bool
    {
        $criteria = $doc->data['criteria'] ?? [];
        $stage = max($criteria['stage'] ?? 0, $criteria['min_stage'] ?? 0);
        $snapshot = $this->states->snapshot();

        return $snapshot !== null && $stage > max([0, ...array_column($snapshot->stages, 'number')]);
    }

    public static function canSeeWall(User $owner, ?User $viewer): bool
    {
        return $owner->show_badges || ($viewer !== null && ($viewer->id === $owner->id || $viewer->hasRole('admin')));
    }

    /**
     * One badge card. `$earned` maps the player's active levels to their unlock time; null is the catalogue view.
     *
     * @param  array<int, CarbonInterface>|null  $earned
     * @return array<string, mixed>
     */
    public function card(AchievementDocument $doc, ?array $earned = null, ?int $progress = null, ?string $locale = null): array
    {
        $levels = $doc->levels();
        $top = $earned ? max(array_keys($earned)) : null;
        $shown = $doc->level($top ?? $levels[0]['level']);
        $next = null;
        foreach ($levels as $level) {
            if ($top === null || $level['level'] > $top) {
                $next = $level;
                break;
            }
        }
        $masked = $top === null && $doc->visibility() !== 'visible';
        $share = $this->rarity->share($doc->id(), $shown['level']);
        $window = $doc->window();

        return [
            'id' => $doc->id(),
            'name' => $masked ? null : $doc->name($locale, $top ?? ($doc->hasLevels() ? $shown['level'] : null)),
            'description' => $masked ? null : $doc->description($locale, $shown['level']),
            'hint' => $masked ? $doc->text('hint', $locale) : null,
            'category' => $doc->category(),
            'visibility' => $doc->visibility(),
            'masked' => $masked,
            'tier' => $shown['tier'],
            'level' => $shown['level'],
            'levels' => count($levels),
            'series' => $doc->hasLevels(),
            'points' => ScoreService::points($shown['tier']),
            'icon' => $doc->iconUrl(128),
            'earned' => $top !== null,
            'unlocked_at' => $top === null ? null : $earned[$top]->toIso8601String(),
            'share' => $share,
            'band' => $share === null ? null : RarityService::band($share),
            'share_label' => $share === null ? null : self::percent($share, $locale),
            'retired' => ($doc->data['status'] ?? null) === 'retired',
            'window' => $window === null ? null : ['from' => $window['from']->toDateString(), 'until' => $window['until']->toDateString()],
            'progress' => $earned === null || $next === null || ! $doc->isCounter() ? null
                : ['value' => min($progress ?? 0, $next['target']), 'target' => $next['target']],
            'next_level' => $earned === null ? null : $next['level'] ?? null,
        ];
    }

    /** @return array<int, CarbonInterface> level => unlock time, per achievement id */
    private function earnedBy(User $user): array
    {
        $earned = [];
        foreach (UserAchievement::where('user_id', $user->id)->active()->get() as $unlock) {
            $earned[$unlock->achievement_id][$unlock->level] = $unlock->unlocked_at;
        }

        return $earned;
    }

    /**
     * The badge wall of a profile, or `['private' => true]` when the viewer may not see it.
     *
     * @return array<string, mixed>
     */
    public function wall(User $owner, ?User $viewer, ?string $locale = null): array
    {
        if (! self::canSeeWall($owner, $viewer)) {
            return ['private' => true];
        }
        $earned = $this->earnedBy($owner);
        $progress = DB::table('achievement_progress')->where('user_id', $owner->id)->pluck('value', 'achievement_id')->all();

        $categories = array_fill_keys(self::CATEGORIES, []);
        $secretsLeft = 0;
        $count = 0;
        foreach ($this->catalogue->listed() as $doc) {
            $mine = $earned[$doc->id()] ?? null;
            if ($mine === null && $this->needsMissingStage($doc)) {
                continue;
            }
            $retired = ($doc->data['status'] ?? null) === 'retired';
            if ($mine === null && ($retired || $doc->visibility() === 'secret')) {
                $secretsLeft += ! $retired && $doc->visibility() === 'secret' ? 1 : 0;

                continue;
            }
            $count += $mine === null ? 0 : count($mine);
            $categories[$doc->category()][] = $this->card($doc, $mine ?? [], (int) ($progress[$doc->id()] ?? 0), $locale);
        }

        return [
            'private' => false,
            'score' => $this->scores->of($owner->id),
            'earned' => $count,
            'secrets_left' => $secretsLeft,
            'rarity_shown' => $this->rarity->showsRarity(),
            'categories' => array_filter($categories),
            'showcase' => $this->showcase($owner, $earned, $locale),
            'picked' => DB::table('user_badge_showcase')->where('user_id', $owner->id)->orderBy('slot')->get(['achievement_id', 'level'])
                ->map(fn ($row) => $row->achievement_id)->all(),
        ];
    }

    /**
     * The three badges at the top of a profile and on the podium: the player's picks, else their most impressive ones:
     * highest tier, then rarest (once rarity shows), then most recent.
     *
     * @return list<array<string, mixed>>
     */
    public function showcase(User $owner, ?array $earned = null, ?string $locale = null): array
    {
        $earned ??= $this->earnedBy($owner);
        $picked = DB::table('user_badge_showcase')->where('user_id', $owner->id)->orderBy('slot')->pluck('achievement_id')->all();
        $cards = [];
        foreach ($picked as $id) {
            $doc = $this->catalogue->document($id);
            if ($doc !== null && isset($earned[$id])) {
                $cards[] = $this->card($doc, $earned[$id], null, $locale);
            }
        }
        if ($cards !== []) {
            return $cards;
        }

        $all = [];
        foreach ($earned as $id => $levels) {
            $doc = $this->catalogue->document($id);
            if ($doc !== null) {
                $all[] = $this->card($doc, $levels, null, $locale);
            }
        }
        usort($all, fn (array $a, array $b) => [self::TIER_RANK[$b['tier']] ?? 0, $a['share'] ?? 1, $b['unlocked_at']] <=> [self::TIER_RANK[$a['tier']] ?? 0, $b['share'] ?? 1, $a['unlocked_at']]);

        return array_slice($all, 0, (int) config('achievements.showcase_size'));
    }

    /**
     * Saves the player's picks: achievements they hold, at most three, in order. An empty list goes back to the
     * default (the most impressive).
     *
     * @param  list<string>  $ids
     * @return list<string> the saved ids
     */
    public function setShowcase(User $owner, array $ids): array
    {
        $earned = $this->earnedBy($owner);
        $ids = array_slice(array_values(array_unique(array_filter($ids, fn ($id) => is_string($id) && isset($earned[$id])))), 0, (int) config('achievements.showcase_size'));
        DB::transaction(function () use ($owner, $ids, $earned) {
            DB::table('user_badge_showcase')->where('user_id', $owner->id)->delete();
            foreach ($ids as $slot => $id) {
                DB::table('user_badge_showcase')->insert(['user_id' => $owner->id, 'slot' => $slot + 1, 'achievement_id' => $id, 'level' => max(array_keys($earned[$id]))]);
            }
        });

        return $ids;
    }

    /**
     * The public catalogue: every published achievement but the secret ones, by category.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function catalogue(?string $locale = null): array
    {
        $categories = array_fill_keys(self::CATEGORIES, []);
        foreach ($this->catalogue->published() as $doc) {
            if ($doc->visibility() !== 'secret' && ! $this->needsMissingStage($doc)) {
                $categories[$doc->category()][] = $this->card($doc, null, null, $locale);
            }
        }

        return array_filter($categories);
    }

    /**
     * A badge page: its levels with rarity, the first player who earned it and the last ten, among public walls.
     * Hidden and secret badges show only to players who hold them.
     *
     * @return array<string, mixed>|null
     */
    public function page(string $id, ?User $viewer, ?string $locale = null): ?array
    {
        $doc = $this->catalogue->document($id);
        if ($doc === null) {
            return null;
        }
        $mine = $viewer === null ? [] : ($this->earnedBy($viewer)[$id] ?? []);
        if ($doc->visibility() !== 'visible' && $mine === []) {
            return null;
        }
        $public = fn () => UserAchievement::query()->where('achievement_id', $id)->active()
            ->whereHas('user', fn ($q) => $q->where('show_badges', true))->with('user.team');
        $levels = array_map(fn (array $level) => [
            ...$level,
            'name' => $doc->name($locale, $doc->hasLevels() ? $level['level'] : null),
            'description' => $doc->description($locale, $level['level']),
            'points' => ScoreService::points($level['tier']),
            'share' => $this->rarity->share($id, $level['level']),
            'band' => ($share = $this->rarity->share($id, $level['level'])) === null ? null : RarityService::band($share),
            'holders' => UserAchievement::where(['achievement_id' => $id, 'level' => $level['level']])->active()->count(),
        ], $doc->levels());
        $player = fn (UserAchievement $unlock) => ['name' => $unlock->user->name, 'uuid' => $unlock->user->uuid, 'team' => $unlock->user->team?->name,
            'level' => $unlock->level, 'unlocked_at' => $unlock->unlocked_at];

        return [
            'card' => $this->card($doc, $mine === [] ? null : $mine, null, $locale),
            'mine' => $mine !== [],
            'levels' => $levels,
            'first' => ($first = $public()->orderBy('unlocked_at')->orderBy('id')->first()) === null ? null : $player($first),
            'recent' => $this->recentEarners($id),
            'rarity_shown' => $this->rarity->showsRarity(),
        ];
    }

    /**
     * The ten latest public earners, one line per player at the highest level they reached.
     *
     * @return list<array{name: string, uuid: ?string, team: ?string, level: int, unlocked_at: Carbon}>
     */
    private function recentEarners(string $id): array
    {
        $rows = DB::table('user_achievements as ua')->join('users as u', 'u.id', '=', 'ua.user_id')
            ->where('ua.achievement_id', $id)->whereNull('ua.revoked_at')->where('u.show_badges', true)
            ->groupBy('ua.user_id')->selectRaw('ua.user_id, MAX(ua.level) as level, MAX(ua.unlocked_at) as unlocked_at')
            ->orderByDesc('unlocked_at')->limit(10)->get();
        $users = User::with('team')->whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');

        return $rows->map(fn ($row) => ['name' => $users[$row->user_id]->name, 'uuid' => $users[$row->user_id]->uuid, 'team' => $users[$row->user_id]->team?->name,
            'level' => (int) $row->level, 'unlocked_at' => Carbon::parse($row->unlocked_at)])->values()->all();
    }

    /**
     * Public walls of players who appear in rankings, by achievement score; ties go to whoever got there first.
     *
     * @return Collection<int, array{rank: int, user: User, score: int}>
     */
    public function scoreboard(int $limit): Collection
    {
        $query = User::query()->join('user_achievement_scores as s', 's.user_id', '=', 'users.id')
            ->where('users.show_badges', true)->where('users.show_in_rankings', true)->where('s.score', '>', 0)
            ->orderByDesc('s.score')->orderBy('s.reached_at')->orderBy('users.id')
            ->select('users.*', 's.score as achievement_score')->with('team')->limit($limit);

        return $query->get()->values()->map(fn (User $user, int $index) => ['rank' => $index + 1, 'user' => $user, 'score' => (int) $user->achievement_score]);
    }

    /** "12 %", with one decimal under 10 % so a rare badge never reads "0 %". */
    public static function percent(float $share, ?string $locale = null): string
    {
        $value = $share * 100;

        return __('common.number.percent', ['value' => number_format($value, $value < 10 && $value > 0 ? 1 : 0, __('common.number.decimal', [], $locale), __('common.number.thousands', [], $locale))], $locale);
    }
}
