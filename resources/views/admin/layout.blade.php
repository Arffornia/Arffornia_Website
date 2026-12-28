<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <x-themeScript />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="{{ asset('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}">
    <link rel="stylesheet" href="{{ asset('css/layout.css') }}">
    <link rel="stylesheet" href="{{ asset('css/ui.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/admin.css') }}">

    <link rel="icon" type="image/png" href="{{ asset('images/ui/logo.png') }}">

    @vite(['resources/css/app.css', 'resources/js/toasts.ts'])

    @yield('extraHead')

    {{-- The title section is already escaped by @section. --}}
    <title>{!! (View::hasSection('title') ? View::getSection('title') . ' · ' : '') . e(__('admin.eyebrow')) . ' · Arffornia' !!}</title>
</head>

@php
    $adminSections = array_filter([
        ['route' => 'adminPanel', 'active' => 'adminPanel', 'label' => __('admin.nav.dashboard'), 'icon' => 'cube'],
        ['route' => 'admin.news.index', 'active' => 'admin.news.*', 'label' => __('admin.nav.news'), 'icon' => 'scroll'],
        ['route' => 'admin.shop.index', 'active' => 'admin.shop.*', 'label' => __('admin.nav.shop'), 'icon' => 'crate'],
        ['route' => 'admin.achievements.index', 'active' => 'admin.achievements.*', 'label' => __('admin.nav.achievements'), 'icon' => 'trophy'],
        ['route' => 'launcherImages', 'active' => 'launcherImages*', 'label' => __('admin.nav.launcher_images'), 'icon' => 'image'],
        ['route' => 'admin.progression', 'active' => 'admin.progression', 'label' => __('admin.nav.progression_editor'), 'icon' => 'tree'],
        ['route' => 'admin.progression.stats', 'active' => 'admin.progression.stats', 'label' => __('admin.nav.progression_stats'), 'icon' => 'chart'],
        ['route' => 'admin.tutorials.funnel', 'active' => 'admin.tutorials.*', 'label' => __('admin.nav.tutorial_funnel'), 'icon' => 'users'],
        ['route' => 'admin.journal', 'active' => 'admin.journal', 'label' => __('admin.nav.journal'), 'icon' => 'scroll'],
        ['route' => 'admin.crash-reports.index', 'active' => 'admin.crash-reports.*', 'label' => __('admin.nav.crash_reports'), 'icon' => 'flame'],
        ['route' => 'admin.problem-reports.index', 'active' => 'admin.problem-reports.*', 'label' => __('admin.nav.problem_reports'), 'icon' => 'warn'],
        config('contracts.enabled') ? ['route' => 'admin.contracts.index', 'active' => 'admin.contracts.*', 'label' => __('admin.nav.contracts'), 'icon' => 'crate'] : null,
    ]);
@endphp

<body class="ui-admin">
    <x-ui.navbar />
    <x-ui.toasts />

    <nav class="ui-admin-nav" aria-label="{{ __('admin.sections') }}">
        <div class="ui-wrap ui-admin-nav__bar">
            @foreach ($adminSections as $section)
                <a href="{{ route($section['route']) }}" @if (request()->routeIs($section['active'])) aria-current="page" @endif>
                    <x-ui.px-icon :name="$section['icon']" /><span>{{ $section['label'] }}</span>
                </a>
            @endforeach
        </div>
    </nav>

    <main>
        @yield('content')
    </main>

    <x-ui.footer />

    @yield('script')
</body>

</html>
