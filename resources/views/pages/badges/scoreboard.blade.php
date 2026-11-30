@extends('layout')

@section('title', __('badges.scoreboard.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/badges.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page badges">
        <div class="badges__head">
            <x-ui.page-head :eyebrow="__('badges.scoreboard.eyebrow')" :title="__('badges.scoreboard.title')" :lead="__('badges.scoreboard.lead')" />
            <x-ui.button :href="route('badges')" variant="ghost">{{ __('badges.catalogue.link') }} →</x-ui.button>
        </div>

        <x-ui.panel>
            @if ($rows->isEmpty())
                <div class="ui-empty">
                    <x-ui.hex as="span"><x-ui.px-icon name="trophy" /></x-ui.hex>
                    <p>{{ __('badges.scoreboard.empty') }}</p>
                </div>
            @else
                <ol class="badges-board" data-scoreboard>
                    @foreach ($rows as $row)
                        <li @class(['badges-board__row', 'is-podium' => $row['rank'] <= 3])>
                            <span class="badges-board__rank">{{ $row['rank'] }}</span>
                            <a class="badges-board__who" href="{{ url('/profile/' . rawurlencode($row['user']->name)) }}">
                                <x-ui.mc-player :uuid="$row['user']->uuid" :name="$row['user']->name" />
                                <span><b>{{ $row['user']->name }}</b><small>{{ $row['user']->team?->name ?? __('home.hall.solo') }}</small></span>
                            </a>
                            <span class="badges-board__show">
                                @foreach ($showcases[$row['user']->id] ?? [] as $badge)
                                    <x-badge :badge="$badge" size="sm" title="{{ $badge['name'] }}" />
                                @endforeach
                            </span>
                            <span class="badges-board__score">{{ trans_choice('badges.points', $row['score'], ['count' => number_format($row['score'], 0, __('common.number.decimal'), __('common.number.thousands'))]) }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-ui.panel>
        <p class="badges__note">{{ __('badges.scoreboard.privacy') }}</p>
    </div>
@endsection
