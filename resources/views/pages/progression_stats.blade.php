@extends('layout')

@section('title', __('progression_stats.player_title', ['name' => $player->name]))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/profile.css') }}">
@endsection

@php
    $locale = app()->getLocale();
    $icon = fn (string $item) => url('/icons/128/' . implode('/', array_map('rawurlencode', explode('/', str_replace(':', '/', $item)))) . '.png');
@endphp

@section('content')
    <div class="ui-wrap profile profile-stats">
        @if ($stats === null)
            <x-profile.head :user="$player" :eyebrow="__('progression_stats.player_eyebrow')" />
            <x-profile.tabs :user="$player" current="stats" :settings="$settings" />
            <x-ui.panel><p class="profile-empty">{{ __('progression_stats.no_model') }}</p></x-ui.panel>
        @else
            @php
                $percent = (int) round($stats['ratio'] * 100);
                $current = collect($stats['stages'])->firstWhere('number', $stats['open_stage']);
                $playtimeTotal = collect($stats['stages'])->sum(fn ($stage) => $stage['playtime_seconds'] ?? 0);
                $adventureSeconds = collect($stats['stages'])->sum(fn ($stage) => $stage['seconds'] ?? 0);
                $peakDay = max(array_column($stats['playtime_days'], 'seconds'));
                $axisStep = $peakDay > 7200 ? 7200 : 1200;
                $maxDay = max($axisStep, (int) ceil($peakDay / $axisStep) * $axisStep);
                $playtimeTracked = collect($stats['playtime_days'])->sum('seconds') > 0 || $playtimeTotal > 0;
                $teamTotal = max(1, collect($stats['members'])->sum('completed'));
                $isRanked = $stats['done'] > 0;
                // A placeholder name ("Stage 2", untranslated) repeats the badge: only a real name is shown.
                $stageName = fn (array $stage) => in_array($stage['name'], [(string) $stage['number'], __('progression_stats.stage_badge', ['number' => $stage['number']], 'en'), __('progression_stats.stage_badge', ['number' => $stage['number']], 'fr')], true) ? null : $stage['name'];
                $tags = array_values(array_filter([
                    __('progression_stats.stage_badge', ['number' => $stats['open_stage']]),
                    $current ? $stageName($current) : null,
                    $player->team ? $player->team->name : __('profile.solo'),
                ]));
            @endphp

            <x-profile.head :user="$player" :eyebrow="__('progression_stats.player_eyebrow')" :tags="$tags">
                <div class="pstats-ring" role="img" aria-label="{{ __('progression_stats.ring_label', ['done' => $stats['done'], 'total' => $stats['total'], 'percent' => $percent]) }}">
                    <svg viewBox="0 0 120 120" aria-hidden="true">
                        <polygon class="pstats-ring__track" points="60,6 106.8,33 106.8,87 60,114 13.2,87 13.2,33" />
                        <polygon class="pstats-ring__value" points="60,6 106.8,33 106.8,87 60,114 13.2,87 13.2,33" pathLength="100" stroke-dasharray="{{ $percent }} 100" />
                    </svg>
                    <div class="pstats-ring__text" aria-hidden="true">
                        <b><x-percent :ratio="$stats['ratio']" /></b>
                        <span>{{ __('progression_stats.ring_caption') }}</span>
                    </div>
                </div>
            </x-profile.head>

            <x-profile.tabs :user="$player" current="stats" :settings="$settings" />

            <div class="pstats-tiles">
                <div class="ui-panel ui-tile">
                    <div class="ui-tile__label"><x-ui.px-icon name="star" /><span>{{ __('progression_stats.overall') }}</span></div>
                    <b class="ui-tile__value" data-stat="overall">{{ number_format($stats['done'], 0, __('common.number.decimal'), __('common.number.thousands')) }}</b>
                    <span class="ui-tile__unit">{{ __('progression_stats.of_total', ['total' => number_format($stats['total'], 0, __('common.number.decimal'), __('common.number.thousands'))]) }}</span>
                </div>
                <div class="ui-panel ui-tile">
                    <div class="ui-tile__label"><x-ui.px-icon name="cube" /><span>{{ __('progression_stats.open_stage') }}</span></div>
                    <b class="ui-tile__value" data-stat="open-stage">{{ $stats['open_stage'] }}</b>
                    <span class="ui-tile__unit">{{ $current ? $stageName($current) : '' }}</span>
                </div>
                <div class="ui-panel ui-tile">
                    <div class="ui-tile__label"><x-ui.px-icon name="trophy" /><span>{{ __('progression_stats.rank') }}</span></div>
                    <b class="ui-tile__value" data-stat="rank">@if ($isRanked){{ __('progression_stats.rank_short', ['rank' => $stats['rank']]) }}@else-@endif</b>
                    <span class="ui-tile__unit">{{ $isRanked ? trans_choice('progression_stats.rank_among', $stats['ranked'], ['ranked' => $stats['ranked']]) : __('progression_stats.rank_none') }}</span>
                </div>
                <div class="ui-panel ui-tile">
                    <div class="ui-tile__label"><x-ui.px-icon name="clock" /><span>{{ __('progression_stats.playtime') }}</span></div>
                    <b class="ui-tile__value" data-stat="playtime">@if ($playtimeTracked)<x-duration :seconds="$playtimeTotal" />@else-@endif</b>
                    <span class="ui-tile__unit">{{ $playtimeTracked ? __('progression_stats.playtime_hint') : __('progression_stats.playtime_untracked') }}</span>
                </div>
                <div class="ui-panel ui-tile">
                    <div class="ui-tile__label"><x-ui.px-icon name="flame" /><span>{{ __('progression_stats.adventure') }}</span></div>
                    <b class="ui-tile__value" data-stat="adventure"><x-duration :seconds="$adventureSeconds" /></b>
                    <span class="ui-tile__unit">{{ __('progression_stats.adventure_hint') }}</span>
                </div>
            </div>

            <div class="pstats-grid">
                <x-ui.panel as="section" class="profile-card pstats-wide" aria-labelledby="pstats-stages">
                    <header class="profile-card__h"><h2 class="ui-h3" id="pstats-stages">{{ __('progression_stats.per_stage_title') }}</h2></header>
                    <ol class="pstats-stages">
                        @foreach ($stats['stages'] as $stage)
                            @php($isCurrent = $stage['number'] === $stats['open_stage'])
                            <li @class(['pstats-stage', 'is-current' => $isCurrent]) data-stage="{{ $stage['number'] }}">
                                <x-ui.hex as="span" size="sm" :on="$isCurrent" aria-hidden="true">{{ $stage['number'] }}</x-ui.hex>
                                <div class="pstats-stage__body">
                                    <div class="pstats-stage__head">
                                        <h3>{{ __('progression_stats.stage_badge', ['number' => $stage['number']]) }}@if ($stageName($stage)) <span>{{ $stageName($stage) }}</span>@endif</h3>
                                        <span @class(['ui-tag', 'pstats-tag--on' => $isCurrent])>{{ $isCurrent ? __('progression_stats.stage_current') : __('progression_stats.stage_passed') }}</span>
                                    </div>
                                    <x-ui.progress :current="$stage['done']" :max="$stage['total']" :label="__('progression_stats.milestones_done')" />
                                    <dl class="pstats-stage__meta">
                                        <div><dt>{{ __('progression_stats.time') }}</dt><dd data-col="time"><x-duration :seconds="$stage['seconds']" /></dd></div>
                                        <div><dt>{{ __('progression_stats.playtime') }}</dt><dd data-col="playtime"><x-duration :seconds="$stage['playtime_seconds']" /></dd></div>
                                        @if ($stage['opened_at'] !== null)
                                            <div><dt>{{ __('progression_stats.opened') }}</dt><dd><time datetime="{{ $stage['opened_at'] }}">{{ \Illuminate\Support\Carbon::parse($stage['opened_at'])->locale($locale)->isoFormat('ll') }}</time></dd></div>
                                        @endif
                                    </dl>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </x-ui.panel>

                <x-ui.panel as="section" class="profile-card" aria-labelledby="pstats-playtime">
                    <header class="profile-card__h"><h2 class="ui-h3" id="pstats-playtime">{{ __('progression_stats.playtime_title', ['days' => count($stats['playtime_days'])]) }}</h2></header>
                    @if ($playtimeTracked)
                        <div class="pstats-chart">
                            <ul class="pstats-chart__axis" aria-hidden="true">
                                <li><x-duration :seconds="$maxDay" /></li>
                                <li><x-duration :seconds="intdiv($maxDay, 2)" /></li>
                                <li>0</li>
                            </ul>
                            <ol class="pstats-columns" aria-label="{{ __('progression_stats.playtime_title', ['days' => count($stats['playtime_days'])]) }}">
                                @foreach ($stats['playtime_days'] as $i => $day)
                                    @php($date = \Illuminate\Support\Carbon::parse($day['day'])->locale($locale))
                                    <li data-day="{{ $day['day'] }}" @class(['is-labeled' => $i % 7 === 0 || $loop->last, 'is-zero' => $day['seconds'] === 0])>
                                        <span class="pstats-columns__bar" style="--v: {{ round($day['seconds'] / $maxDay, 4) }}"></span>
                                        <span class="ui-visually-hidden">{{ $date->isoFormat('D MMM') }}: <x-duration :seconds="$day['seconds']" /></span>
                                        <span class="pstats-columns__label" aria-hidden="true">{{ $date->isoFormat('D') }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @else
                        <div class="pstats-empty">
                            <x-ui.hex as="span" size="lg"><x-ui.px-icon name="clock" /></x-ui.hex>
                            <b>{{ __('progression_stats.playtime_untracked') }}</b>
                            <p>{{ __('progression_stats.playtime_empty') }}</p>
                        </div>
                    @endif
                </x-ui.panel>

                <x-ui.panel as="section" class="profile-card" aria-labelledby="pstats-recent">
                    <header class="profile-card__h"><h2 class="ui-h3" id="pstats-recent">{{ __('progression_stats.recent_title') }}</h2></header>
                    @if ($stats['recent'] === [])
                        <div class="pstats-empty">
                            <x-ui.hex as="span" size="lg"><x-ui.px-icon name="star" /></x-ui.hex>
                            <b>{{ __('progression_stats.recent_empty_title') }}</b>
                            <p>{{ __('progression_stats.recent_empty') }}</p>
                        </div>
                    @else
                        <ul class="pstats-list">
                            @foreach ($stats['recent'] as $milestone)
                                <li class="profile-mil" data-milestone="{{ $milestone['key'] }}">
                                    <x-ui.hex as="span" size="lg">@if ($milestone['item'] !== null)<img src="{{ $icon($milestone['item']) }}" alt="" width="32" height="32" loading="lazy">@else<x-ui.px-icon name="star" />@endif</x-ui.hex>
                                    <div class="profile-mil__body">
                                        <b>{{ $milestone['title'] }}</b>
                                        <small>{{ __('progression_stats.stage_badge', ['number' => $milestone['stage']]) }} · <time datetime="{{ $milestone['completed_at'] }}">{{ \Illuminate\Support\Carbon::parse($milestone['completed_at'])->locale($locale)->diffForHumans() }}</time></small>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.panel>

                <x-ui.panel as="section" class="profile-card pstats-wide" aria-labelledby="pstats-team">
                    <header class="profile-card__h">
                        <h2 class="ui-h3" id="pstats-team">{{ __('progression_stats.team_title') }}</h2>
                        <a class="ui-eyebrow profile-more" href="{{ route('progression.player.team', ['playerName' => $player->name]) }}" data-team-link>{{ __('progression_stats.team_link') }} →</a>
                    </header>
                    <ul class="pstats-members">
                        @foreach ($stats['members'] as $member)
                            <li>
                                @if ($member['name'] !== null)
                                    <x-ui.mc-player :uuid="$uuids[$member['name']] ?? null" :name="$member['name']" />
                                @else
                                    <x-ui.hex as="span" size="sm" aria-hidden="true">?</x-ui.hex>
                                @endif
                                <x-ui.progress :current="$member['completed']" :max="$teamTotal" :label="$member['name'] ?? __('progression_stats.former_members')"
                                    :value="trans_choice('progression_stats.member_milestones', $member['completed'], ['count' => $member['completed']])" />
                            </li>
                        @endforeach
                    </ul>
                </x-ui.panel>
            </div>
        @endif
    </div>
@endsection
