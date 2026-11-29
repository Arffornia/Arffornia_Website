<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <x-themeScript />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="{{ asset('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/layout.css') }}">
    <link rel="stylesheet" href="{{ asset('css/ui.css') }}">

    <link rel="icon" type="image/png" href="{{ asset('images/ui/logo.png') }}">

    @vite(['resources/css/app.css'])

    @yield('extraHead')

    <title>Arffornia</title>
</head>

<body>
    <x-ui.navbar :links="[
        ['href' => route('adminPanel'), 'label' => __('nav.admin_panel')],
        ['href' => route('launcherImages'), 'label' => __('nav.launcher_images')],
        ['href' => route('admin.news.index'), 'label' => __('nav.news_admin')],
        ['href' => route('admin.shop.index'), 'label' => __('nav.shop_admin')],
        ['href' => route('admin.progression'), 'label' => __('nav.progression_editor')],
        ['href' => route('admin.progression.stats'), 'label' => __('nav.progression_stats')],
    ]" />

    <main>
        @yield('content')
    </main>

    <x-ui.footer />

    @yield('script')
</body>

</html>
