@extends('layout')

@section('title', __('wardrobe.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/shop.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/wardrobe.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page wardrobe">
        <x-ui.page-head :eyebrow="__('wardrobe.eyebrow')" :title="__('wardrobe.title')" :lead="__('wardrobe.lead')" />

        @if ($closet['slots'] === [] && $closet['team'] === [])
            <x-ui.panel class="ui-empty wardrobe-empty" data-wardrobe-empty>
                <x-ui.hex as="span"><x-ui.px-icon name="star" /></x-ui.hex>
                <h2 class="ui-h3">{{ __('wardrobe.empty_title') }}</h2>
                <p>{{ __('wardrobe.empty_what') }}</p>
                <p>{{ __('wardrobe.empty_how') }}</p>
                @unless ($isAllDrawn)
                    <p>{{ $isAnythingDrawn ? __('wardrobe.empty_partly_drawn') : __('wardrobe.empty_not_drawn') }}</p>
                @endunless
                <div class="wardrobe-empty__acts">
                    <x-ui.button :href="url('/profile') . '#profile-path-title'" size="sm">{{ __('wardrobe.see_path') }}</x-ui.button>
                    <x-ui.button :href="url('/shop')" variant="ghost" size="sm">{{ __('wardrobe.see_shop') }}</x-ui.button>
                </div>
            </x-ui.panel>
        @else
            @if ($closet['slots'] !== [] && ! in_array(true, array_column($closet['slots'], 'drawn'), true))
                <x-ui.panel class="shop-notice" data-wardrobe-notice>
                    <x-ui.px-icon name="clock" />
                    <div>
                        <h2 class="ui-h3">{{ __('wardrobe.not_drawn_title') }}</h2>
                        <p>{{ __('wardrobe.not_drawn_text') }}</p>
                    </div>
                </x-ui.panel>
            @endif

            <div class="wardrobe-slots">
                @foreach ($closet['slots'] as $group)
                    @php($unseenChoice = $group['drawn'] ? collect($group['items'])->first(fn (array $item) => $item['chosen'] && ! $item['drawn']) : null)
                    {{-- The page comes back to this section after a change: it takes the focus, so a screen reader reads the new choice. --}}
                    <section class="wardrobe-slot" id="slot-{{ $group['slot'] }}" tabindex="-1" aria-labelledby="slot-{{ $group['slot'] }}-title slot-{{ $group['slot'] }}-choice{{ $group['drawn'] ? '' : ' slot-' . $group['slot'] . '-drawn' }}{{ $unseenChoice ? ' note-' . $group['slot'] . '-' . $unseenChoice['id'] : '' }}">
                        <header class="wardrobe-slot__head">
                            <h2 class="ui-h3" id="slot-{{ $group['slot'] }}-title">{{ __('wardrobe.slots.' . $group['slot']) }}</h2>
                            <p id="slot-{{ $group['slot'] }}-choice">{{ $group['chosen'] === null ? __('wardrobe.nothing_chosen') : __('wardrobe.now', ['name' => $group['chosen']]) }}</p>
                            @unless ($group['drawn'])
                                <span class="ui-tag" id="slot-{{ $group['slot'] }}-drawn">{{ __('wardrobe.not_drawn') }}</span>
                            @endunless
                        </header>
                        <ul class="wardrobe-items">
                            @foreach ($group['items'] as $cosmetic)
                                <x-wardrobe-item :cosmetic="$cosmetic" :player="$player" :tagged="$group['drawn'] && ! $cosmetic['drawn']" />
                            @endforeach
                        </ul>
                    </section>
                @endforeach

                @if ($closet['team'] !== [])
                    <section class="wardrobe-slot" id="slot-team" tabindex="-1" data-wardrobe-team aria-labelledby="wardrobe-team-title">
                        <header class="wardrobe-slot__head">
                            <h2 class="ui-h3" id="wardrobe-team-title">{{ __('wardrobe.team_title') }}</h2>
                            <p>{{ __('wardrobe.team_text') }}</p>
                        </header>
                        <ul class="wardrobe-items">
                            @foreach ($closet['team'] as $cosmetic)
                                <x-wardrobe-item :cosmetic="$cosmetic" :player="$player" :choosable="false" :tagged="! $cosmetic['drawn']" />
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>

            <x-ui.panel class="wardrobe-more">
                <p>{{ __('wardrobe.more') }}</p>
                <x-ui.button :href="url('/shop')" variant="ghost" size="sm">{{ __('wardrobe.see_shop') }}</x-ui.button>
            </x-ui.panel>
        @endif

        <x-ui.button :href="url('/profile')" variant="ghost" size="sm">← {{ __('wardrobe.back') }}</x-ui.button>
    </div>
@endsection
