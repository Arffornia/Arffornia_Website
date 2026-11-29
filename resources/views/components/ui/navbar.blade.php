{{--
    Site header. Without $links it shows the public menu (plus Admin for admins); the admin layout passes its own.
    The slot holds page-specific actions (the progression search).
--}}
@props(['links' => null])

@php
    $user = auth()->user();
    $viewerOn = in_array(config('progression.viewer'), ['fixture', 'api'], true);
    $links ??= array_values(array_filter([
        ['href' => url('/wiki'), 'label' => __('nav.wiki')],
        $viewerOn ? ['href' => route('progression'), 'label' => __('nav.progression')] : ['href' => '/stages', 'label' => __('nav.stages')],
        ['href' => route('mods'), 'label' => __('nav.mods')],
        ['href' => url('/news'), 'label' => __('nav.news')],
        ['href' => url('/shop'), 'label' => __('nav.shop')],
        ['href' => url('/vote'), 'label' => __('nav.vote')],
        ['href' => url('/reglement'), 'label' => __('nav.rules')],
        ['href' => config('site.map_url'), 'label' => __('nav.map')],
        $user?->hasRole('admin') ? ['href' => route('adminPanel'), 'label' => __('nav.admin'), 'class' => 'ui-nav__admin'] : null,
    ]));
    $here = url()->current();
@endphp

<header class="ui-nav" data-site-header>
    <div class="ui-wrap ui-nav__bar">
        <a class="ui-brand" href="{{ url('/') }}"><img src="{{ asset('images/ui/logo.png') }}" alt="" width="32" height="32"><span>Arffornia</span></a>

        <nav class="ui-nav__links" id="site-nav" aria-label="{{ __('nav.menu') }}">
            @foreach ($links as $link)
                <a href="{{ $link['href'] }}" @class([$link['class'] ?? null]) @if ($link['href'] === $here || ($link['href'] !== url('/') && str_starts_with($here, $link['href'] . '/'))) aria-current="page" @endif>{{ $link['label'] }}</a>
            @endforeach
            @guest
                <a href="{{ route('login') }}" class="ui-nav__menu-only">{{ __('nav.login') }}</a>
            @endguest
            <x-ui.lang-switch class="ui-nav__menu-only" />
        </nav>

        <div class="ui-nav__actions">
            {{ $slot }}

            <x-ui.lang-switch />

            <x-ui.hex class="ui-theme" data-theme-toggle data-label-dark="{{ __('nav.theme_dark') }}" data-label-light="{{ __('nav.theme_light') }}">
                <svg class="ui-theme__sun" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4V2M12 22v-2M4.9 4.9 3.5 3.5M20.5 20.5l-1.4-1.4M4 12H2M22 12h-2M4.9 19.1l-1.4 1.4M20.5 3.5l-1.4 1.4M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10z"/></svg>
                <svg class="ui-theme__moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/></svg>
            </x-ui.hex>

            @if ($user)
                <x-ui.hex :href="url('/profile')" on class="ui-avatar" title="{{ __('nav.profile') }}" aria-label="{{ __('nav.profile') }}">
                    <img src="https://minotar.net/helm/{{ rawurlencode($user->name) }}/48" alt="" width="24" height="24">
                </x-ui.hex>
            @else
                <x-ui.button :href="route('login')" variant="ghost" size="sm" class="ui-nav__login">{{ __('nav.login') }}</x-ui.button>
            @endif

            <x-ui.hex class="ui-nav__burger" data-nav-toggle aria-controls="site-nav" aria-expanded="false" aria-label="{{ __('nav.menu') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </x-ui.hex>
        </div>
    </div>
</header>
<script>
    (function () {
        var KEY = 'arffornia.theme';
        var root = document.documentElement;
        var header = document.currentScript.previousElementSibling;
        var themeButtons = header.querySelectorAll('[data-theme-toggle]');
        function sync() {
            var dark = root.dataset.theme === 'dark';
            themeButtons.forEach(function (b) {
                var label = dark ? b.dataset.labelLight : b.dataset.labelDark;
                b.title = label;
                b.setAttribute('aria-label', label);
            });
        }
        function apply(theme, store) {
            root.dataset.theme = theme;
            if (store) { try { localStorage.setItem(KEY, theme); } catch (e) {} }
            sync();
            window.dispatchEvent(new CustomEvent('arffornia:theme', { detail: { theme: theme } }));
        }
        window.ArfforniaTheme = {
            get: function () { return root.dataset.theme === 'dark' ? 'dark' : 'light'; },
            set: function (theme) { apply(theme === 'dark' ? 'dark' : 'light', true); },
        };
        themeButtons.forEach(function (b) {
            b.addEventListener('click', function () { window.ArfforniaTheme.set(root.dataset.theme === 'dark' ? 'light' : 'dark'); });
        });
        if (window.matchMedia) {
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
                var stored = null;
                try { stored = localStorage.getItem(KEY); } catch (err) {}
                if (stored !== 'light' && stored !== 'dark') apply(e.matches ? 'dark' : 'light', false);
            });
        }
        sync();

        var burger = header.querySelector('[data-nav-toggle]');
        burger.addEventListener('click', function () {
            var open = header.toggleAttribute('data-nav-open');
            burger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    })();
</script>
