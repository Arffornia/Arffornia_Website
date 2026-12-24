@extends('admin.layout')

@section('title', __('admin.dashboard.title'))

@section('content')
    @php
        $cards = [
            ['route' => 'admin.news.index', 'key' => 'news', 'icon' => 'scroll'],
            ['route' => 'admin.shop.index', 'key' => 'shop', 'icon' => 'crate'],
            ['route' => 'launcherImages', 'key' => 'launcher_images', 'icon' => 'image'],
            ['route' => 'admin.progression', 'key' => 'progression_editor', 'icon' => 'tree'],
            ['route' => 'admin.progression.stats', 'key' => 'progression_stats', 'icon' => 'chart'],
            ['route' => 'admin.tutorials.funnel', 'key' => 'tutorial_funnel', 'icon' => 'users'],
            ['route' => 'admin.crash-reports.index', 'key' => 'crash_reports', 'icon' => 'flame'],
            ['route' => 'admin.problem-reports.index', 'key' => 'problem_reports', 'icon' => 'warn'],
        ];
    @endphp
    <div class="ui-wrap ui-page ui-admin-page">
        <x-ui.page-head :eyebrow="__('admin.eyebrow')" :title="__('admin.dashboard.title')" :lead="__('admin.dashboard.lead')" />

        <ul class="ui-admin-cards">
            @foreach ($cards as $card)
                <li>
                    <a class="ui-panel ui-panel--lines ui-admin-card" href="{{ route($card['route']) }}">
                        <x-ui.hex as="span" size="lg"><x-ui.px-icon :name="$card['icon']" /></x-ui.hex>
                        <span class="ui-admin-card__text">
                            <h2 class="ui-h3">{{ __('admin.nav.' . $card['key']) }}</h2>
                            <span>{{ __('admin.dashboard.' . $card['key']) }}</span>
                        </span>
                        <span class="ui-more" aria-hidden="true">{{ __('admin.dashboard.open') }} →</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
@endsection
