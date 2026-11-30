@extends('layout')

@section('title', __('badges.catalogue.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/badges.css') }}">
@endsection

@php($total = collect($categories)->flatten(1)->count())

@section('content')
    <div class="ui-wrap ui-page badges" data-badge-wall>
        <div class="badges__head">
            <x-ui.page-head :eyebrow="__('badges.catalogue.eyebrow')" :title="__('badges.catalogue.title')" :lead="__('badges.catalogue.lead')" />
            <x-ui.button :href="route('badges.scoreboard')" variant="ghost">{{ __('badges.scoreboard.link') }} →</x-ui.button>
        </div>

        <x-ui.panel class="badges__how">
            <ul class="badges__tiers">
                @foreach (\App\Achievements\AchievementDocument::TIERS as $tier)
                    <li>
                        <x-badge size="sm" aria-hidden="true" :badge="['tier' => $tier, 'earned' => true, 'masked' => false, 'icon' => url('/icons/128/minecraft/' . ['bronze' => 'copper_ingot', 'silver' => 'iron_ingot', 'gold' => 'gold_ingot', 'diamond' => 'diamond'][$tier] . '.png'), 'name' => '']" />
                        <span><b class="badge-tier badge-tier--{{ $tier }}">{{ __('badges.tiers.' . $tier) }}</b><small>{{ __('badges.tier_hints.' . $tier) }} · {{ trans_choice('badges.points', \App\Achievements\ScoreService::points($tier), ['count' => \App\Achievements\ScoreService::points($tier)]) }}</small></span>
                    </li>
                @endforeach
            </ul>
            <p class="badges__note">{{ __('badges.catalogue.note') }}</p>
        </x-ui.panel>

        @if ($total === 0)
            <x-ui.panel class="ui-empty"><p>{{ __('badges.catalogue.empty') }}</p></x-ui.panel>
        @else
            <div class="badges__chips" role="group" aria-label="{{ __('badges.categories_label') }}">
                <x-ui.chip :pressed="true" data-badge-filter="" :count="$total">{{ __('badges.all') }}</x-ui.chip>
                @foreach ($categories as $category => $cards)
                    <x-ui.chip data-badge-filter="{{ $category }}" :count="count($cards)">{{ __('badges.categories.' . $category) }}</x-ui.chip>
                @endforeach
            </div>

            @foreach ($categories as $category => $cards)
                <section class="badges__group" data-badge-group="{{ $category }}" aria-labelledby="cat-{{ $category }}">
                    <h2 class="ui-h3 badges__group-title" id="cat-{{ $category }}">{{ __('badges.categories.' . $category) }}</h2>
                    <div class="badges__grid">
                        @foreach ($cards as $card)
                            {{-- The catalogue shows every badge in its colours: grey means "not yours yet" only on a wall. --}}
                            <x-badge-card :badge="[...$card, 'earned' => true]" />
                        @endforeach
                    </div>
                </section>
            @endforeach
        @endif
    </div>
@endsection

@section('script')
    @vite(['resources/js/badges.ts'])
@endsection
