<?php

namespace App\Recap;

use App\Contracts\ContractEngine;
use App\Models\OrbitalContract;
use App\Models\Progression;
use App\Models\Team;
use App\Models\User;
use App\Progression\PlayerStatsService;
use App\Progression\ProgressionStateService;
use App\Progression\Snapshot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "While you were away" (spec 033, section 4): one fact per rule, in a fixed order, so never more than five. Facts and
 * one next step; never what was lost. Texts are in the request's locale.
 *
 * Who is named: a teammate who shows when they are online. Other teams appear by team name unless their progression is
 * private or every member left the rankings; a player alone is never named.
 */
class Recap
{
    private const NAME_LENGTH = 40;

    private const MILESTONES_NAMED = 2;

    private const TEAMS_NAMED = 3;

    public function __construct(
        private readonly ProgressionStateService $states,
        private readonly ContractEngine $contracts,
    ) {}

    /** @return array{shown: bool, since: string|null, facts: list<array<string, mixed>>} */
    public function for(User $player, ?CarbonImmutable $since): array
    {
        $now = CarbonImmutable::now();
        if ($since === null || $since->gt($now->subHours((int) config('recap.min_hours')))) {
            return ['shown' => false, 'since' => $since?->toIso8601ZuluString(), 'facts' => []];
        }
        $since = $since->max($now->subDays((int) config('recap.max_days')));

        $snapshot = $this->states->snapshot();
        $progression = $player->activeProgression;
        $team = $player->team !== null && $player->team->progression_id === $progression?->id ? $player->team : null;

        return [
            'shown' => true,
            'since' => $since->toIso8601ZuluString(),
            'facts' => array_values(array_filter([
                $team === null || $snapshot === null ? null : $this->teamMilestones($player, $team, $snapshot, $since),
                $team === null ? null : $this->teamStage($team, $since),
                $this->otherStages($progression, $since),
                config('contracts.enabled') ? $this->contract($player, $since) : null,
                $progression === null || $snapshot === null ? null : $this->nextStep($progression, $snapshot, $team !== null),
            ])),
        ];
    }

    /** @return array<string, mixed>|null */
    private function teamMilestones(User $player, Team $team, Snapshot $snapshot, CarbonImmutable $since): ?array
    {
        $done = $this->states->countedCompletions($snapshot)->where('progression_id', $team->progression_id)
            ->where('completed_at', '>', $since)
            ->where(fn ($query) => $query->whereNull('completed_by')->orWhere('completed_by', '!=', $player->uuid))
            ->orderByDesc('completed_at')->orderByDesc('id')->get(['milestone_key', 'completed_by']);
        if ($done->isEmpty()) {
            return null;
        }

        $titles = $done->take(self::MILESTONES_NAMED)
            ->map(fn ($row) => __('recap.quote', ['text' => PlayerStatsService::localized($snapshot->milestones[$row->milestone_key]['title'] ?? null) ?? $row->milestone_key]))->all();
        $by = User::whereIn('uuid', $done->pluck('completed_by')->filter()->unique()->all())
            ->where('team_id', $team->id)->where('show_online', true)->orderBy('name')->pluck('name')->all();
        $more = $done->count() - count($titles);

        return $this->fact('team_milestones', trans_choice('recap.team_milestones', $more, [
            'milestones' => $more > 0 ? implode(', ', $titles) : self::sentence($titles),
        ]).($by === [] ? '' : __('recap.by', ['names' => self::sentence($by)])), [
            'milestones' => $done->pluck('milestone_key')->all(),
            'players' => $by,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function teamStage(Team $team, CarbonImmutable $since): ?array
    {
        $stage = $this->openings($since)->where('progression_id', $team->progression_id)->max('stage_number');

        return $stage === null ? null : $this->fact('team_stage', __('recap.team_stage', ['stage' => $stage]), ['stage' => (int) $stage]);
    }

    /** @return array<string, mixed>|null */
    private function otherStages(?Progression $own, CarbonImmutable $since): ?array
    {
        $opened = $this->openings($since)->where('progression_id', '!=', $own->id ?? 0)
            ->whereIn('progression_id', Progression::where(fn ($query) => $query->whereNull('is_public')->orWhere('is_public', true))->select('id'))
            ->groupBy('progression_id')->selectRaw('progression_id, MAX(stage_number) as stage, MAX(occurred_at) as last_at')
            ->orderByDesc('stage')->orderByDesc('last_at')->orderBy('progression_id')->get();
        $names = $this->publicNames($opened->pluck('progression_id'));
        $teams = $opened->filter(fn ($row) => isset($names[$row->progression_id]))
            ->map(fn ($row) => ['name' => $names[$row->progression_id], 'stage' => (int) $row->stage])->unique()->values();
        if ($teams->isEmpty()) {
            return null;
        }

        $named = $teams->take(self::TEAMS_NAMED);
        $lines = $named->map(fn (array $team) => __('recap.other_stage', $team))->all();
        // Only our own words take a capital; a team name stays as its players wrote it.
        if (in_array($named[0]['name'], [__('recap.a_team'), __('recap.a_solo_player')], true)) {
            $lines[0] = Str::ucfirst($lines[0]);
        }

        return $this->fact('other_stages', trans_choice('recap.other_stages', $teams->count() - $named->count(), [
            'teams' => implode(', ', $lines),
        ]), ['teams' => $named->all()]);
    }

    /**
     * What others may read of who opened a stage: progression id => name, hidden ones left out.
     *
     * @param  Collection<int, mixed>  $progressionIds
     * @return array<int, string>
     */
    private function publicNames(Collection $progressionIds): array
    {
        $names = [];
        foreach (Team::with(['members', 'founder'])->whereIn('progression_id', $progressionIds)->get() as $team) {
            $hidden = $team->members->where('show_in_rankings', false);
            if ($team->members->isEmpty() || $hidden->count() === $team->members->count()) {
                continue;
            }
            // FTB names a party "<founder>'s Party" by default, and keeps that name when they leave or change theirs.
            $founder = $team->founder?->show_in_rankings === false ? $team->founder : null;
            $isNamedAfterHidden = $founder !== null && preg_match("/['’]s party$/iu", $team->name) === 1
                || $hidden->push($founder)->whereNotNull()->contains(fn (User $member) => str_contains(mb_strtolower($team->name), mb_strtolower($member->name)));
            $name = self::chatName($team->name);
            $names[$team->progression_id] = $isNamedAfterHidden || $name === '' ? __('recap.a_team') : $name;
        }
        $solo = User::whereIn('active_progression_id', $progressionIds)->whereNull('team_id')->where('show_in_rankings', true)->pluck('active_progression_id');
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

    /** @return array<string, mixed>|null */
    private function contract(User $player, CarbonImmutable $since): ?array
    {
        $contract = $this->contracts->live();
        if ($contract === null) {
            return null;
        }
        $crates = (int) DB::table('orbital_contract_players')->where('contract_id', $contract->id)->where('user_id', $player->id)->value('crates');
        $isCompleted = $contract->status === OrbitalContract::STATUS_COMPLETED;
        if ($isCompleted && $crates > 0 && $contract->completed_at->lte($since)) {
            return null;
        }

        $text = 'recap.contract.'.($isCompleted ? 'completed' : 'open').($crates > 0 ? '_shared' : '');

        return $this->fact('contract', __($text, [
            'name' => $contract->name[app()->getLocale()] ?? $contract->name['en'],
            'delivered' => min($contract->delivered, $contract->goal),
            'goal' => $contract->goal,
        ]), ['contract_id' => $contract->id, 'status' => $contract->status, 'player_crates' => $crates]);
    }

    /** @return array<string, mixed>|null */
    private function nextStep(Progression $progression, Snapshot $snapshot, bool $inTeam): ?array
    {
        $state = $this->states->state($progression);
        $key = in_array($state['target'], $state['next'], true) ? $state['target'] : $state['next'][0] ?? null;
        if ($key === null) {
            return null;
        }

        return $this->fact('next_step', __($inTeam ? 'recap.next_step_team' : 'recap.next_step', [
            'milestone' => PlayerStatsService::localized($snapshot->milestones[$key]['title'] ?? null) ?? $key,
        ]), ['milestone' => $key]);
    }

    private function openings(CarbonImmutable $since): Builder
    {
        return DB::table('progression_events')->where('type', ProgressionStateService::EVENT_STAGE)->where('occurred_at', '>', $since)
            ->whereNotIn('progression_id', Progression::unusedIds());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, text: string, data: array<string, mixed>}
     */
    private function fact(string $type, string $text, array $data): array
    {
        return ['type' => $type, 'text' => $text, 'data' => $data];
    }

    /** @param list<string> $items */
    private static function sentence(array $items): string
    {
        return collect($items)->join(', ', __('recap.and'));
    }
}
