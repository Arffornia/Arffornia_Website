<?php

namespace App\Recap;

use App\Models\Progression;
use App\Models\Team;
use App\Models\User;
use App\Progression\PlayerStatsService;
use App\Progression\ProgressionStateService;
use App\Progression\Snapshot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What the recap of a player and the journal of an evening share: which progressions may be told, under which name, and
 * what comes next. Another team appears by team name unless its progression is private or every member left the
 * rankings; a player alone is never named.
 */
class RecapRules
{
    private const NAME_LENGTH = 40;

    public function __construct(private readonly ProgressionStateService $states) {}

    /** @return EloquentBuilder<Progression> ids of the progressions anyone may read, for a `whereIn` */
    public static function publicIds(): EloquentBuilder
    {
        return Progression::where(fn ($query) => $query->whereNull('is_public')->orWhere('is_public', true))->select('id');
    }

    /**
     * What others may read of who opened a stage: progression id => name, hidden ones left out.
     *
     * @param  Collection<int, mixed>  $progressionIds
     * @param  list<string>  $switches  user settings that hide a player when off
     * @return array<int, string>
     */
    public function publicNames(Collection $progressionIds, array $switches = ['show_in_rankings']): array
    {
        $isHidden = fn (User $player) => array_any($switches, fn (string $switch) => ! $player->getAttribute($switch));
        $names = [];
        foreach (Team::with(['members', 'founder'])->whereIn('progression_id', $progressionIds)->get() as $team) {
            $hidden = $team->members->filter($isHidden);
            if ($team->members->isEmpty() || $hidden->count() === $team->members->count()) {
                continue;
            }
            // FTB names a party "<founder>'s Party" by default, and keeps that name when they leave or change theirs.
            $founder = $team->founder !== null && $isHidden($team->founder) ? $team->founder : null;
            $isNamedAfterHidden = $founder !== null && preg_match("/['’]s party$/iu", $team->name) === 1
                || $hidden->push($founder)->whereNotNull()->contains(fn (User $member) => str_contains(mb_strtolower($team->name), mb_strtolower($member->name)));
            $name = self::chatName($team->name);
            $names[$team->progression_id] = $isNamedAfterHidden || $name === '' ? __('recap.a_team') : $name;
        }
        $solo = User::whereIn('active_progression_id', $progressionIds)->whereNull('team_id')->where(array_fill_keys($switches, true))->pluck('active_progression_id');
        foreach ($solo as $progressionId) {
            $names[$progressionId] ??= __('recap.a_solo_player');
        }

        return $names;
    }

    /** Players choose team names, and these are read in a chat: one short line, without the game's colour codes. */
    private static function chatName(string $name): string
    {
        return Str::limit(Str::squish((string) preg_replace(['/§./u', '/\p{C}+/u'], ['', ' '], $name)), self::NAME_LENGTH);
    }

    /** Stages opened after $since, and before $until when given. */
    public function openings(CarbonImmutable $since, ?CarbonImmutable $until = null): Builder
    {
        return DB::table('progression_events')->where('type', ProgressionStateService::EVENT_STAGE)->where('occurred_at', '>', $since)
            ->when($until, fn ($query) => $query->where('occurred_at', '<', $until))
            ->whereNotIn('progression_id', Progression::unusedIds());
    }

    /** The goal the players chose when it can be done now, else the first one they can start. */
    public function nextGoal(Progression $progression, Snapshot $snapshot): ?string
    {
        $state = $this->states->state($progression);

        return in_array($state['target'], $state['next'], true) ? $state['target'] : $state['next'][0] ?? null;
    }

    public static function title(Snapshot $snapshot, string $key): string
    {
        return PlayerStatsService::localized($snapshot->milestones[$key]['title'] ?? null) ?? $key;
    }

    public static function quotedTitle(Snapshot $snapshot, string $key): string
    {
        return __('recap.quote', ['text' => self::title($snapshot, $key)]);
    }

    /** @param list<string> $items */
    public static function sentence(array $items): string
    {
        return collect($items)->join(', ', __('recap.and'));
    }
}
