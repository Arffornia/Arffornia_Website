@extends('layout')

@section('title', __('vote.eyebrow'))

@section('extraHead')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('css/pages/vote.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page vote-wrapper">
        <x-ui.page-head :eyebrow="__('vote.eyebrow')" :title="__('vote.title')" :lead="$isClosed ? null : __('vote.lead', ['reward' => $reward])" />

        <div class="vote-container">
            <x-ui.panel as="section" lines class="vote-sites-column">
                <h2 class="ui-h3">{{ __('vote.sites') }}</h2>
                <div class="content">
                    @if ($isClosed)
                        <p class="vote-empty">{{ __('vote.closed') }}</p>
                    @elseif (auth()->check())
                        <ol class="vote-steps">
                            <li><x-ui.hex as="span" size="sm">1</x-ui.hex>{{ __('vote.step_open') }}</li>
                            <li><x-ui.hex as="span" size="sm">2</x-ui.hex>{{ __('vote.step_check') }}</li>
                        </ol>
                        @forelse ($votingSites as $key => $site)
                            <div class="site-card">
                                <x-ui.hex as="span" size="lg"><x-ui.px-icon name="check" /></x-ui.hex>
                                <div class="block-text">
                                    <p class="title-mini">{{ $site['name'] }}</p>
                                    <p class="cooldown-text">{{ __('vote.cooldown', ['hours' => $site['cooldown_hours']]) }}</p>
                                </div>
                                <div class="actions">
                                    <x-ui.button :href="str_replace('{player}', auth()->user()->name, $site['url'])" variant="ghost" size="sm" target="_blank" rel="noopener" class="action-btn" title="{{ __('vote.open_site') }}">{{ __('vote.vote_button') }}</x-ui.button>
                                    <x-ui.button size="sm" class="action-btn verify-btn" data-site-key="{{ $key }}" title="{{ __('vote.verify') }}">{{ __('vote.check_button') }}</x-ui.button>
                                </div>
                            </div>
                        @empty
                            <p class="vote-empty">{{ __('vote.no_sites') }}</p>
                        @endforelse
                    @else
                        <p class="vote-empty">{{ __('vote.login_required') }}</p>
                        <x-ui.button :href="route('login')" size="sm">{{ __('nav.login') }}</x-ui.button>
                    @endif
                </div>
            </x-ui.panel>

            @unless ($isClosed && $allTimeTop->isEmpty())
            <div class="leaderboards-column">
                <x-ui.panel as="section" class="leaderboard">
                    <h2 class="ui-h3">{{ __('vote.monthly_leaderboard') }}</h2>
                    @if ($monthlyTop->isNotEmpty())
                        <ol>
                            @foreach ($monthlyTop as $user)
                                <li>
                                    <x-ui.hex as="span" size="sm" :on="$loop->first" aria-label="{{ __('vote.rank', ['rank' => $loop->iteration]) }}">{{ $loop->iteration }}</x-ui.hex>
                                    <x-ui.mc-player :uuid="$user->uuid" :name="$user->name" />
                                    <a class="player-name" href="{{ url('/profile/' . rawurlencode($user->name)) }}">{{ $user->name }}</a>
                                    <span class="vote-count">{{ trans_choice('common.votes', $user->votes_count, ['count' => $user->votes_count]) }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <p class="vote-empty">{{ __('vote.no_votes_month') }}</p>
                    @endif
                </x-ui.panel>
                <x-ui.panel as="section" class="leaderboard">
                    <h2 class="ui-h3">{{ __('vote.all_time_leaderboard') }}</h2>
                    @if ($allTimeTop->isNotEmpty())
                        <ol>
                            @foreach ($allTimeTop as $user)
                                <li>
                                    <x-ui.hex as="span" size="sm" :on="$loop->first" aria-label="{{ __('vote.rank', ['rank' => $loop->iteration]) }}">{{ $loop->iteration }}</x-ui.hex>
                                    <x-ui.mc-player :uuid="$user->uuid" :name="$user->name" />
                                    <a class="player-name" href="{{ url('/profile/' . rawurlencode($user->name)) }}">{{ $user->name }}</a>
                                    <span class="vote-count">{{ trans_choice('common.votes', $user->votes_count, ['count' => $user->votes_count]) }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <p class="vote-empty">{{ __('vote.no_votes') }}</p>
                    @endif
                </x-ui.panel>
            </div>
            @endunless
        </div>
    </div>
@endsection

@section('script')
    <script>
        window.VoteI18n = @json(__('vote.js'));
    </script>
    @vite(['resources/js/vote.js'])
@endsection
