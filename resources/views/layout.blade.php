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

    <link rel="icon" type="image/png" href="{{ asset('images/ui/logo.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/ui.ts', 'resources/js/toasts.ts'])

    @yield('extraHead')

    {{-- Translations for public/js widgets (window.ArfforniaI18n.widgets.*) --}}
    <script>
        window.ArfforniaI18n = {
            locale: @json(app()->getLocale()),
            widgets: @json(__('widgets')),
        };
    </script>

    {{-- The title section is already escaped by @section. --}}
    <title>{!! View::hasSection('title') ? View::getSection('title') . ' · ' : '' !!}Arffornia</title>
</head>

<body>
    <x-ui.navbar>@yield('headerSearch')</x-ui.navbar>
    <x-ui.toasts />

    <main>
        @yield('content')
    </main>

    <x-ui.footer />

    @yield('script')
</body>

</html>
