@extends('layout')

@php
    $card = $page['card'];
    $locale = app()->getLocale();
    $date = fn ($value) => \Illuminate\Support\Carbon::parse($value)->locale($locale)->isoFormat('ll');
@endphp

@section('title', $card['name'] ?? __('badges.hidden_name'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/badges.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page badges badge-page">
        <a class="ui-eyebrow badge-page__back" href="{{ route('badges') }}">← {{ __('badges.catalogue.title') }}</a>

        <x-ui.panel lines class="badge-page__hero">
            <x-badge :badge="[...$card, 'masked' => false, 'earned' => true]" size="lg" />
            <div>
                <x-ui.eyebrow>{{ __('badges.categories.' . $card['category']) }}</x-ui.eyebrow>
                <h1 class="ui-h1">{{ $card['series'] ? \Illuminate\Support\Str::beforeLast($card['name'], ' ') : $card['name'] }}</h1>
                <p class="badge-page__desc">{{ $page['levels'][0]['description'] }}</p>
                @if ($page['mine'])
                    <p class="badge-page__mine"><x-ui.px-icon name="check" /> {{ __('badges.page.yours', ['date' => $date($card['unlocked_at'])]) }}</p>
                @endif
                @if ($card['retired'])
                    <p class="badge-card__note">{{ $card['window'] ? __('badges.retired_dated', ['from' => $date($card['window']['from']), 'until' => $date($card['window']['until'])]) : __('badges.retired') }}</p>
                @elseif ($card['window'])
                    <p class="badge-card__note">{{ __('badges.window', ['from' => $date($card['window']['from']), 'until' => $date($card['window']['until'])]) }}</p>
                @endif
            </div>
        </x-ui.panel>

        <div class="badge-page__grid">
            <x-ui.panel as="section" class="badge-page__levels" aria-labelledby="levels-title">
                <h2 class="ui-h3" id="levels-title">{{ count($page['levels']) > 1 ? __('badges.page.levels') : __('badges.page.rarity') }}</h2>
                <ul>
                    @foreach ($page['levels'] as $level)
                        <li>
                            <x-badge size="sm" aria-hidden="true" :badge="[...$card, 'tier' => $level['tier'], 'masked' => false, 'earned' => true]" />
                            <span class="badge-page__level">
                                <b>{{ $level['name'] }}</b>
                                <small>{{ $level['description'] }}</small>
                            </span>
                            <span class="badge-page__stat">
                                <span class="badge-tier badge-tier--{{ $level['tier'] }}">{{ __('badges.tiers.' . $level['tier']) }}</span>
                                <small>{{ trans_choice('badges.points', $level['points'], ['count' => $level['points']]) }}</small>
                                @if ($level['band'] !== null)
                                    <small class="badge-band badge-band--{{ $level['band'] }}">{{ __('badges.bands.' . $level['band']) }} · {{ \App\Achievements\BadgeService::percent($level['share']) }}</small>
                                @else
                                    <small>{{ trans_choice('badges.page.holders', $level['holders'], ['count' => $level['holders']]) }}</small>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
                @unless ($page['rarity_shown'])
                    <p class="badges__note">{{ __('badges.rarity_later', ['count' => config('achievements.rarity_min_eligible')]) }}</p>
                @endunless
            </x-ui.panel>

            <x-ui.panel as="section" class="badge-page__earners" aria-labelledby="earners-title">
                <h2 class="ui-h3" id="earners-title">{{ __('badges.page.earners') }}</h2>
                @if ($page['first'])
                    <a class="badge-page__first" href="{{ url('/profile/' . rawurlencode($page['first']['name'])) }}">
                        <x-ui.mc-player :uuid="$page['first']['uuid']" :name="$page['first']['name']" />
                        <span><small>{{ __('badges.page.first') }}</small><b>{{ $page['first']['name'] }}</b><small>{{ $date($page['first']['unlocked_at']) }}</small></span>
                    </a>
                    <ol class="badge-page__recent">
                        @foreach ($page['recent'] as $player)
                            <li>
                                <a href="{{ url('/profile/' . rawurlencode($player['name'])) }}">
                                    <x-ui.mc-player :uuid="$player['uuid']" :name="$player['name']" />
                                    <b>{{ $player['name'] }}</b>
                                    <small>@if (count($page['levels']) > 1){{ \App\Achievements\AchievementDocument::roman($player['level']) }} · @endif{{ $player['team'] ?? __('home.hall.solo') }}</small>
                                </a>
                                <time datetime="{{ $player['unlocked_at']->toIso8601String() }}">{{ $player['unlocked_at']->locale($locale)->shortRelativeToNowDiffForHumans() }}</time>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <p class="profile-empty">{{ __('badges.page.nobody') }}</p>
                @endif
            </x-ui.panel>
        </div>
    </div>
@endsection
