{{--
    Site header. Without $links it shows the public menu (plus Admin for admins); the admin layout passes its own.
    The slot holds page-specific actions (the progression search).
--}}
@props(['links' => null])

@php
    $user = auth()->user();
    // Progression, the guide, the shop and the vote are what players come for; the rest of the server sits in one menu.
    $links ??= array_values(array_filter([
        ['href' => route('progression'), 'label' => __('nav.progression')],
        ['href' => url('/wiki'), 'label' => __('nav.wiki')],
        ['href' => url('/shop'), 'label' => __('nav.shop')],
        ['href' => url('/vote'), 'label' => __('nav.vote')],
        ['id' => 'nav-server', 'label' => __('nav.server'), 'title' => __('nav.server_title'), 'children' => array_values(array_filter([
            config('contracts.enabled') ? ['href' => route('contract'), 'label' => __('nav.contract'), 'hint' => __('nav.hints.contract'), 'iso' => 'season'] : null,
            ['href' => url('/news'), 'label' => __('nav.news'), 'hint' => __('nav.hints.news'), 'iso' => 'news'],
            ['href' => route('mods'), 'label' => __('nav.mods'), 'hint' => __('nav.hints.mods'), 'iso' => 'mods'],
            ['href' => route('badges'), 'label' => __('nav.badges'), 'hint' => __('nav.hints.badges'), 'iso' => 'badges'],
            ['href' => url('/reglement'), 'label' => __('nav.rules'), 'hint' => __('nav.hints.rules'), 'iso' => 'rules'],
            ['href' => config('site.map_url'), 'label' => __('nav.map'), 'hint' => __('nav.hints.map'), 'iso' => 'map', 'external' => true],
        ]))],
        $user?->hasRole('admin') ? ['href' => route('adminPanel'), 'label' => __('nav.admin'), 'class' => 'ui-nav__admin'] : null,
    ]));
    $here = url()->current();
    $isHere = fn (string $href) => $href === $here || ($href !== url('/') && str_starts_with($here, $href . '/'));
@endphp

<header class="ui-nav" data-site-header>
    <div class="ui-wrap ui-nav__bar">
        <a class="ui-brand" href="{{ url('/') }}"><img src="{{ asset('images/ui/logo.png') }}" alt="" width="32" height="32"><span>Arffornia</span></a>

        <nav class="ui-nav__links" id="site-nav" aria-label="{{ __('nav.menu') }}">
            @foreach ($links as $link)
                @if (isset($link['children']))
                    @php($groupHere = collect($link['children'])->contains(fn (array $child) => $isHere($child['href'])))
                    <div class="ui-nav__group" data-nav-group>
                        <button type="button" class="ui-nav__group-btn" aria-expanded="false" aria-controls="{{ $link['id'] }}" @if ($groupHere) data-current @endif>
                            {{ $link['label'] }}<svg viewBox="0 0 12 12" aria-hidden="true"><path d="M3 4.5 6 7.5 9 4.5"/></svg>
                        </button>
                        <div class="ui-nav__menu" id="{{ $link['id'] }}">
                            <div class="ui-nav__panel">
                                <p class="ui-eyebrow ui-nav__menu-head" aria-hidden="true">{{ $link['title'] ?? $link['label'] }}</p>
                                <div class="ui-nav__tiles">
                                    @foreach ($link['children'] as $child)
                                        <a class="ui-nav__tile" href="{{ $child['href'] }}" @if ($isHere($child['href'])) aria-current="page" @endif @if ($child['external'] ?? false) rel="noopener" target="_blank" @endif>
                                            <span class="ui-nav__tile-icon"><x-ui.iso-icon :name="$child['iso']" size="lg" /></span>
                                            <span><b>{{ $child['label'] }}@if ($child['external'] ?? false)<span class="ui-nav__ext" aria-hidden="true">↗</span><span class="ui-visually-hidden">{{ __('nav.new_tab') }}</span>@endif</b><small>{{ $child['hint'] }}</small></span>
                                            <svg class="ui-nav__tile-go" viewBox="0 0 14 14" aria-hidden="true"><path d="M5 3l4 4-4 4"/></svg>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                @else
                    <a href="{{ $link['href'] }}" @class([$link['class'] ?? null]) @if ($isHere($link['href'])) aria-current="page" @endif>{{ $link['label'] }}</a>
                @endif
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
                {{-- Shows where a click goes, like the sun and moon it replaces: lit in dark mode (to light), out in light mode (to dark). --}}
                <x-ui.iso-icon name="lantern_lit" class="ui-theme__lit" />
                <x-ui.iso-icon name="lantern_out" class="ui-theme__out" />
            </x-ui.hex>

            @if ($user)
                <a href="{{ url('/profile') }}" class="ui-nav__me" title="{{ __('nav.profile_of', ['name' => $user->name]) }}" aria-label="{{ __('nav.profile_of', ['name' => $user->name]) }}">
                    <x-ui.mc-player :uuid="$user->uuid" :name="$user->name" />
                </a>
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
            b.addEventListener('click', function () {
                b.setAttribute('data-switching', '');
                clearTimeout(b.switchTimer);
                b.switchTimer = setTimeout(function () { b.removeAttribute('data-switching'); }, 500);
                window.ArfforniaTheme.set(root.dataset.theme === 'dark' ? 'light' : 'dark');
            });
        });
        if (window.matchMedia) {
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
                var stored = null;
                try { stored = localStorage.getItem(KEY); } catch (err) {}
                if (stored !== 'light' && stored !== 'dark') apply(e.matches ? 'dark' : 'light', false);
            });
        }
        sync();

        var hoverable = window.matchMedia('(hover: hover) and (min-width: 1101px)');
        header.querySelectorAll('[data-nav-group]').forEach(function (group) {
            var button = group.querySelector('button');
            var closeTimer;
            var byHover = false;
            function set(open) {
                clearTimeout(closeTimer);
                if (!open) byHover = false;
                group.toggleAttribute('data-open', open);
                button.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            button.addEventListener('click', function () {
                var pinOpen = byHover;
                set(pinOpen || button.getAttribute('aria-expanded') !== 'true');
                byHover = false;
            });
            group.addEventListener('pointerenter', function (e) {
                clearTimeout(closeTimer);
                if (e.pointerType !== 'mouse' || !hoverable.matches || button.getAttribute('aria-expanded') === 'true') return;
                set(true);
                byHover = true;
            });
            group.addEventListener('pointerleave', function (e) {
                if (e.pointerType === 'mouse' && hoverable.matches && byHover) closeTimer = setTimeout(function () { set(false); }, 180);
            });
            var items = Array.prototype.slice.call(group.querySelectorAll('.ui-nav__tile'));
            group.addEventListener('keydown', function (e) {
                var open = button.getAttribute('aria-expanded') === 'true';
                if (e.key === 'Escape' && open) {
                    e.preventDefault();
                    set(false);
                    button.focus();
                    return;
                }
                if (['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(e.key) === -1) return;
                var at = items.indexOf(document.activeElement);
                if (at === -1 && e.target !== button) return;
                e.preventDefault();
                if (!open) set(true);
                var next = e.key === 'Home' ? 0
                    : e.key === 'End' ? items.length - 1
                    : at === -1 ? (e.key === 'ArrowUp' ? items.length - 1 : 0)
                    : (at + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                items[next].focus();
            });
            group.addEventListener('focusout', function (e) { if (!group.contains(e.relatedTarget)) set(false); });
            document.addEventListener('click', function (e) { if (!group.contains(e.target) && !e.target.closest('[data-nav-toggle]')) set(false); });
        });

        var burger = header.querySelector('[data-nav-toggle]');
        burger.addEventListener('click', function () {
            var open = header.toggleAttribute('data-nav-open');
            burger.setAttribute('aria-expanded', open ? 'true' : 'false');
            // In the phone menu, the group holding the current page starts open so its link shows.
            header.querySelectorAll('[data-nav-group]').forEach(function (group) {
                var button = group.querySelector('button');
                if (open && button.hasAttribute('data-current')) {
                    group.setAttribute('data-open', '');
                    button.setAttribute('aria-expanded', 'true');
                }
            });
        });
    })();
</script>
