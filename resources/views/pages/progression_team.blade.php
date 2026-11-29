@extends('layout')

@section('title', $team['team'] ?? $player->name)

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/profile.css') }}">
@endsection

@php
    $locale = app()->getLocale();
    $icon = fn (string $item) => url('/icons/128/' . implode('/', array_map('rawurlencode', explode('/', str_replace(':', '/', $item)))) . '.png');
@endphp

@section('content')
    <div class="ui-wrap profile profile-team">
        <x-profile.head :user="$player" :eyebrow="__('progression_stats.team_eyebrow')" :heading="$team['team'] ?? $player->name" heading-stat="team"
            :tags="$team === null ? [] : [trans_choice('progression_stats.team_members', count(array_filter($team['members'], fn ($m) => $m['name'] !== null)), ['count' => count(array_filter($team['members'], fn ($m) => $m['name'] !== null))])]" />
        <x-profile.tabs :user="$player" current="team" :settings="$settings" />

        @if ($team === null)
            <x-ui.panel><p class="profile-empty">{{ __('progression_stats.no_model') }}</p></x-ui.panel>
        @else
            <div class="pteam-grid">
                @foreach ($team['members'] as $member)
                    <section class="ui-panel profile-card pteam-member" data-member="{{ $member['name'] ?? '' }}">
                        <header class="pteam-member__h">
                            @if ($member['name'] !== null)
                                <x-ui.mc-player :uuid="$uuids[$member['name']] ?? null" :name="$member['name']" />
                            @else
                                <x-ui.hex as="span" size="sm" aria-hidden="true">?</x-ui.hex>
                            @endif
                            <h2 class="ui-h3">{{ $member['name'] ?? __('progression_stats.former_members') }}</h2>
                            <span class="ui-tag" data-col="count">{{ trans_choice('progression_stats.team_milestones', count($member['milestones']), ['count' => count($member['milestones'])]) }}</span>
                        </header>
                        @if ($member['milestones'] === [])
                            <p class="profile-empty">{{ __('progression_stats.team_member_empty') }}</p>
                        @else
                            <ul class="pstats-list">
                                @foreach ($member['milestones'] as $milestone)
                                    <li class="profile-mil" data-milestone="{{ $milestone['key'] }}">
                                        <x-ui.hex as="span" size="lg">@if ($milestone['item'] !== null)<img src="{{ $icon($milestone['item']) }}" alt="" width="32" height="32" loading="lazy">@else<x-ui.px-icon name="star" />@endif</x-ui.hex>
                                        <div class="profile-mil__body">
                                            <b>{{ $milestone['title'] }}</b>
                                            <small>{{ __('progression_stats.stage_badge', ['number' => $milestone['stage']]) }} · <time datetime="{{ $milestone['completed_at'] }}">{{ \Illuminate\Support\Carbon::parse($milestone['completed_at'])->locale($locale)->isoFormat('ll') }}</time></small>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endforeach
            </div>
        @endif
    </div>
@endsection
