<?php

namespace App\Recap;

use App\Achievements\AchievementDocument;
use App\Content\PackVisibility;
use App\Models\Achievement;
use App\Models\OrbitalContract;
use App\Models\Progression;
use App\Models\User;
use App\Models\UserAchievement;
use App\Progression\ProgressionStateService;
use App\Progression\Snapshot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * The evening of the whole server in about five sentences, to paste in a chat the next day. Fixed rules over what the
 * site recorded, no AI. It is read outside the site, so it names a player only when they both appear in rankings and
 * show when they are online, and it stays silent about anything a privacy switch hides.
 */
class EveningJournal
{
    /** Both must be on for a player, or a team named after them, to be named. */
    private const NAME_SWITCHES = ['show_in_rankings', 'show_online'];

    /** With two, the one who did not fall knows who did. */
    private const PLAYERS_FOR_AN_ACCIDENT = 3;

    private const GOALS_NAMED = 3;

    private const STAGES_NAMED = 3;

    private const FIRST_TIMES_NAMED = 2;

    /** The next step comes on top. */
    private const FACTS = 4;

    /** Fewer goals than this is not a record worth telling. */
    private const RECORD_FROM = 3;

    /** Things a player is glad to have done. Votes, playtime and refused recipes are nobody's business. */
    private const PROUD_TRIGGERS = ['item_crafted', 'place_block', 'multiblock_formed', 'entity_killed', 'advancement_earned', 'biomes_explored'];

    private const ACCIDENT = ['trigger' => 'player_died', 'damage_type' => 'minecraft:fall'];

    public function __construct(
        private readonly ProgressionStateService $states,
        private readonly RecapRules $rules,
        private readonly PackVisibility $pack,
    ) {}

    public function text(Evening $evening, string $locale): string
    {
        $before = app()->getLocale();
        app()->setLocale($locale);
        try {
            $day = Evening::local($evening->from)->locale($locale)->isoFormat(__('journal.day_format'));

            return implode("\n", [__('journal.title', ['day' => $day]), ...array_map(self::chatSafe(...), $this->sentences($evening))]);
        } finally {
            app()->setLocale($before);
        }
    }

    /** @return list<string> */
    private function sentences(Evening $evening): array
    {
        $snapshot = $this->states->snapshot();
        $goals = $snapshot === null ? collect() : $this->visibleGoals($evening, $snapshot);
        $unlocks = $this->unlocks($evening);

        $facts = array_values(array_filter([
            $snapshot === null || $goals->isEmpty() ? null : $this->goals($goals, $evening, $snapshot),
            $this->stages($evening),
            $this->contract($evening),
            $this->firstTimes($unlocks),
            $this->accident($unlocks, $evening),
        ]));
        $next = $snapshot === null ? null : $this->nextStep($goals, $snapshot);

        return array_values(array_filter([...($facts === [] ? [__('journal.quiet')] : array_slice($facts, 0, self::FACTS)), $next]));
    }

    /**
     * Goals delivered that evening, newest first. A team change copies goals with their date, so a goal and its copies
     * are one, and hidden as soon as one of them is private.
     *
     * @return Collection<int, stdClass>
     */
    private function visibleGoals(Evening $evening, Snapshot $snapshot): Collection
    {
        $rows = $this->states->countedCompletions($snapshot)->where('completed_at', '>=', $evening->from)->where('completed_at', '<', $evening->to)
            ->orderByDesc('completed_at')->orderByDesc('id')->get(['progression_id', 'milestone_key', 'completed_at', 'completed_by']);
        $public = RecapRules::publicIds()->whereIn('id', $rows->pluck('progression_id')->unique())->pluck('id')->flip();
        $names = $this->rules->publicNames($rows->pluck('progression_id')->unique(), self::NAME_SWITCHES);

        return $rows->groupBy(fn (stdClass $row) => $row->milestone_key.'|'.$row->completed_at)
            ->filter(fn (Collection $copies) => $copies->every(fn (stdClass $row) => $public->has($row->progression_id)))
            ->map(fn (Collection $copies) => $copies->filter(fn (stdClass $row) => isset($names[$row->progression_id]))
                ->sortByDesc(fn (stdClass $row) => $row->completed_by !== null)->first())
            ->filter()->values();
    }

    /** @param Collection<int, stdClass> $goals */
    private function goals(Collection $goals, Evening $evening, Snapshot $snapshot): string
    {
        $titles = $goals->pluck('milestone_key')->unique()->map(fn (string $key) => RecapRules::quotedTitle($snapshot, $key))->values();
        $named = $titles->take(self::GOALS_NAMED)->all();
        $isWhole = $titles->count() === count($named);
        $by = $this->namedPlayers()->whereIn('uuid', $goals->pluck('completed_by')->filter()->unique()->all())->orderBy('name')->pluck('name')->all();

        return trans_choice('journal.goals'.($isWhole ? '' : '_among'), $goals->count(), ['goals' => RecapRules::sentence($named)])
            .($by === [] ? '' : __('journal.thanks', ['names' => RecapRules::sentence($by)]))
            .($this->isRecord($goals->count(), $evening) ? __('journal.record') : '');
    }

    /**
     * More goals than on any day before, days running from noon to noon so that no evening is cut in two; hours over two
     * such days are not one evening. Hidden, replaced and retired goals count before: better no record than a false one.
     */
    private function isRecord(int $count, Evening $evening): bool
    {
        $dayStart = Evening::local($evening->from)->subHours(12)->setTime(12, 0);
        if ($count < self::RECORD_FROM || $evening->to->gt($dayStart->addDay())) {
            return false;
        }
        $best = DB::table('progression_milestones')->where('completed_at', '<', $dayStart->utc())
            ->distinct()->get(['milestone_key', 'completed_at'])
            ->countBy(fn (stdClass $row) => Evening::local(CarbonImmutable::parse($row->completed_at, 'UTC'))->subHours(12)->toDateString())->max();

        return $best !== null && $count > $best;
    }

    private function stages(Evening $evening): ?string
    {
        $opened = $this->rules->openings($evening->from->subSecond(), $evening->to)->whereIn('progression_id', RecapRules::publicIds())
            ->groupBy('progression_id')->selectRaw('progression_id, MAX(stage_number) as stage')
            ->orderByDesc('stage')->orderBy('progression_id')->get();
        $names = $this->rules->publicNames($opened->pluck('progression_id'), self::NAME_SWITCHES);
        $told = $opened->filter(fn (stdClass $row) => isset($names[$row->progression_id]))->take(self::STAGES_NAMED);
        if ($told->isEmpty()) {
            return null;
        }
        $lines = $told->map(fn (stdClass $row) => __('journal.stage'.($this->isFirstOpening((int) $row->progression_id, (int) $row->stage) ? '_first' : ''), [
            'stage' => $row->stage, 'name' => $names[$row->progression_id],
        ]))->unique()->all();

        return Str::ucfirst(implode('; ', $lines)).'.';
    }

    /** Hidden progressions count here, and those that reached the stage before openings were recorded. */
    private function isFirstOpening(int $progressionId, int $stage): bool
    {
        $openings = DB::table('progression_events')->where('type', ProgressionStateService::EVENT_STAGE)->where('stage_number', $stage);

        return (int) (clone $openings)->orderBy('occurred_at')->orderBy('id')->value('progression_id') === $progressionId
            && ! Progression::where('open_stage', '>=', $stage)->whereNotIn('id', $openings->select('progression_id'))->exists();
    }

    private function contract(Evening $evening): ?string
    {
        if (! config('contracts.enabled')) {
            return null;
        }
        $contract = OrbitalContract::where('completed_at', '>=', $evening->from)->where('completed_at', '<', $evening->to)->orderByDesc('completed_at')->first();

        return $contract === null ? null : __('journal.contract', ['name' => $contract->text('name')]);
    }

    /**
     * Badges won in the game that evening by players who show them.
     *
     * @return Collection<int, array{doc: AchievementDocument, unlock: UserAchievement}>
     */
    private function unlocks(Evening $evening): Collection
    {
        $unlocks = UserAchievement::active()->where('source', UserAchievement::SOURCE_GAME)
            ->where('unlocked_at', '>=', $evening->from)->where('unlocked_at', '<', $evening->to)
            ->whereHas('user', fn ($query) => $query->where('show_badges', true)->where('show_in_rankings', true))
            ->orderBy('unlocked_at')->orderBy('id')->get();
        $docs = Achievement::where('status', Achievement::PUBLISHED)->whereIn('id', $unlocks->pluck('achievement_id')->unique())->get()
            ->map(fn (Achievement $achievement) => $achievement->doc())
            ->filter(fn (AchievementDocument $doc) => ! $this->pack->hidesAchievement($doc))
            ->keyBy(fn (AchievementDocument $doc) => $doc->id());

        return $unlocks->toBase()->filter(fn (UserAchievement $unlock) => $docs->has($unlock->achievement_id))
            ->map(fn (UserAchievement $unlock) => ['doc' => $docs[$unlock->achievement_id], 'unlock' => $unlock])->values();
    }

    /** @param Collection<int, array{doc: AchievementDocument, unlock: UserAchievement}> $unlocks */
    private function firstTimes(Collection $unlocks): ?string
    {
        $proud = $unlocks->filter(fn (array $row) => $row['doc']->visibility() === 'visible' && in_array($row['doc']->trigger(), self::PROUD_TRIGGERS, true))
            ->unique(fn (array $row) => $row['doc']->id());
        // Whoever won it before, shown or not, revoked or not: then it is not a first.
        $firstAt = UserAchievement::whereIn('achievement_id', $proud->map(fn (array $row) => $row['doc']->id()))
            ->groupBy('achievement_id')->selectRaw('achievement_id, MIN(unlocked_at) as first_at')->toBase()->pluck('first_at', 'achievement_id');
        $lines = $proud->filter(fn (array $row) => $row['unlock']->unlocked_at->lte(CarbonImmutable::parse($firstAt[$row['doc']->id()], 'UTC')))->take(self::FIRST_TIMES_NAMED)
            ->map(function (array $row) {
                $isShared = UserAchievement::where('achievement_id', $row['doc']->id())->where('unlocked_at', $row['unlock']->unlocked_at)
                    ->distinct()->count('user_id') > 1;
                $name = $isShared ? null : $this->namedPlayers()->whereKey($row['unlock']->user_id)->value('name');
                $badge = __('journal.badge', ['name' => $row['doc']->text('name'), 'description' => $row['doc']->description(level: $row['unlock']->level)]);

                return $badge.($name === null ? '' : __('journal.badge_by', ['name' => $name]));
            })->all();

        return $lines === [] ? null : trans_choice('journal.first_times', count($lines), ['badges' => RecapRules::sentence($lines)]);
    }

    /**
     * A fall that won a badge. Never who, nor which badge since it is a secret one, and nothing at all when too few
     * players were on for it to stay a secret.
     *
     * @param  Collection<int, array{doc: AchievementDocument, unlock: UserAchievement}>  $unlocks
     */
    private function accident(Collection $unlocks, Evening $evening): ?string
    {
        if (! $unlocks->contains(fn (array $row) => array_intersect_key($row['doc']->criteria(), self::ACCIDENT) === self::ACCIDENT)) {
            return null;
        }

        return $this->playersSeen($evening) < self::PLAYERS_FOR_AN_ACCIDENT ? null : __('journal.accident');
    }

    /** Players with a dated trace that evening. Playtime is by day, so it cannot tell who was on together. */
    private function playersSeen(Evening $evening): int
    {
        $delivered = DB::table('progression_events')->whereNotNull('actor')
            ->where('occurred_at', '>=', $evening->from)->where('occurred_at', '<', $evening->to)->distinct()->pluck('actor');
        $won = UserAchievement::where('source', UserAchievement::SOURCE_GAME)
            ->where('unlocked_at', '>=', $evening->from)->where('unlocked_at', '<', $evening->to)->select('user_id');

        return User::whereIn('uuid', $delivered)->orWhereIn('id', $won)->count();
    }

    /**
     * For the group that delivered most that evening, else the one that delivered last.
     *
     * @param  Collection<int, stdClass>  $goals
     */
    private function nextStep(Collection $goals, Snapshot $snapshot): ?string
    {
        $id = $goals->countBy('progression_id')->sortDesc()->keys()->first() ?? $this->lastActive($snapshot);
        $progression = $id === null ? null : Progression::find($id);
        $key = $progression === null ? null : $this->rules->nextGoal($progression, $snapshot);

        return $key === null ? null : __('journal.next', ['goal' => RecapRules::quotedTitle($snapshot, $key)]);
    }

    private function lastActive(Snapshot $snapshot): ?int
    {
        $ids = $this->states->countedCompletions($snapshot)->whereIn('progression_id', RecapRules::publicIds())
            ->groupBy('progression_id')->orderByRaw('MAX(completed_at) DESC')->orderBy('progression_id')->pluck('progression_id');
        $names = $this->rules->publicNames($ids, self::NAME_SWITCHES);

        return $ids->first(fn (int $id) => isset($names[$id]));
    }

    /** @return Builder<User> */
    private function namedPlayers(): Builder
    {
        return User::where(array_fill_keys(self::NAME_SWITCHES, true));
    }

    /** Players choose team names: one must not break the line, nor call everyone once pasted ("@everyone"). */
    private static function chatSafe(string $sentence): string
    {
        return str_replace('@', "@\u{200B}", (string) preg_replace('/\s*\R\s*/u', ' ', $sentence));
    }
}
