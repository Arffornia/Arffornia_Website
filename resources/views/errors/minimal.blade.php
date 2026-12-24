{{--
    Server error pages (5xx). The failure may come from the database, the session, the Vite manifest or the
    navbar itself, so this page only needs translations, static CSS and URL helpers: no auth, no @vite.
--}}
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
    <link rel="stylesheet" href="{{ asset('css/pages/errors.css') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/ui/logo.png') }}">
    <title>{{ __("errors.$key.title") . ' · Arffornia' }}</title>
</head>

<body>
    <header class="ui-nav">
        <div class="ui-wrap ui-nav__bar">
            <a class="ui-brand" href="{{ url('/') }}"><img src="{{ asset('images/ui/logo.png') }}" alt="" width="32" height="32"><span>Arffornia</span></a>
        </div>
    </header>

    <main>
        @include('errors.card')
    </main>

    <x-ui.footer />
</body>

</html>
