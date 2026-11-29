@extends('layout')

@section('title', __('mods.title_short'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/mods.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page mods" data-mods>
        <x-ui.eyebrow>{{ __('mods.eyebrow') }}</x-ui.eyebrow>
        <h1 class="ui-h1 mods__title">{{ __('mods.title', ['count' => $packCount]) }}</h1>
        <p class="mods__lead">{{ __('mods.lead', ['tagged' => count($mods), 'others' => count($others)]) }}</p>

        <x-ui.panel class="mods__tools">
            <label class="mods__search">
                <x-ui.px-icon name="search" />
                <span class="ui-visually-hidden">{{ __('mods.search_label') }}</span>
                <input type="search" data-mods-search placeholder="{{ __('mods.search', ['count' => count($mods)]) }}" autocomplete="off">
            </label>
            <div class="mods__chips" role="group" aria-label="{{ __('mods.tags_label') }}">
                <x-ui.chip :pressed="true" data-mods-tag="" :count="count($mods)">{{ __('mods.all') }}</x-ui.chip>
                @foreach ($tagCounts as $tag => $count)
                    <x-ui.chip data-mods-tag="{{ $tag }}" :count="$count">{{ __('mods.tags.' . $tag) }}</x-ui.chip>
                @endforeach
            </div>
            <p class="mods__count" aria-live="polite" data-mods-count data-template="{{ __('mods.shown') }}">{{ __('mods.shown', ['shown' => count($mods), 'total' => count($mods)]) }}</p>
        </x-ui.panel>

        <div class="mods__grid">
            @foreach ($mods as $mod)
                <x-ui.panel as="article" class="mods__card" id="mod-{{ $mod['id'] }}" data-mod data-name="{{ $mod['name'] }}"
                    data-description="{{ $mod['description'] }}" data-tags="{{ implode(' ', $mod['tags']) }}">
                    <img src="{{ asset($mod['logo']) }}" alt="" width="56" height="56" loading="lazy">
                    <div>
                        <h2 class="ui-h3">{{ $mod['name'] }}</h2>
                        <p>{{ $mod['description'] }}</p>
                        <div class="mods__tags">
                            @foreach ($mod['tags'] as $tag)
                                <x-ui.tag :tag="$tag" />
                            @endforeach
                        </div>
                    </div>
                </x-ui.panel>
            @endforeach
        </div>
        <p class="mods__empty" data-mods-empty hidden>{{ __('mods.empty') }}</p>

        <details class="mods__others">
            <summary>{{ __('mods.others', ['count' => count($others)]) }} <span>{{ __('mods.others_show') }}</span></summary>
            <ul>
                @foreach ($others as $name)
                    <li>{{ $name }}</li>
                @endforeach
            </ul>
        </details>
    </div>
@endsection

@section('script')
    @vite(['resources/js/mods.ts'])
@endsection
