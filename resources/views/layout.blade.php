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

    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/ui.ts', 'public/css/components/notification.css'])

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

    <main>
        @yield('content')
    </main>

    <x-ui.footer />

    @if (session('message') || session('error'))
        <script type="module">
            import {
                showNotification
            } from '{{ Vite::asset('resources/js/notification.js') }}';

            document.addEventListener('DOMContentLoaded', () => {
                const message = @json(session('message') ?? session('error'));
                const type = "{{ session('message') ? 'success' : 'error' }}";

                showNotification(message, type);
            });
        </script>
    @endif

    @yield('script')
</body>

</html>
