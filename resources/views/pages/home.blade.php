@extends('layout')

@php
    $scene = $heroScenes[array_rand($heroScenes)];
    $heroWidths = config('site.hero_widths');
    $heroThemes = ['dark' => '', 'light' => '/day'];
    $heroBase = fn (string $key, string $theme) => asset('images/hero/' . $key . $heroThemes[$theme]);
    $heroVersion = '?v=' . config('site.hero_version');
    // stills: the poster under the video and the whole hero with reduced motion; the browser picks the size
    $heroSrcset = fn (string $key, string $layout, string $theme) => implode(', ', array_map(fn (int $w) => $heroBase($key, $theme) . "/{$layout}-{$w}.webp{$heroVersion} {$w}w", $heroWidths[$layout]));
    $heroSizes = '(max-width: 860px) 100vw, max(100vw, min(192vh, 1776px))';
    $themed = fn (callable $f) => array_combine(array_keys($heroThemes), array_map($f, array_keys($heroThemes)));
    $sceneData = array_map(fn (string $key) => [
        'key' => $key, 'name' => __('home.hero.scenes.' . $key),
        'base' => $themed(fn ($t) => $heroBase($key, $t)),
        'wide' => $themed(fn ($t) => $heroSrcset($key, 'wide', $t)),
        'tall' => $themed(fn ($t) => $heroSrcset($key, 'tall', $t)),
    ], $heroScenes);
    $current = $sceneData[array_search($scene, $heroScenes, true)];
    $boards = array_values(array_filter($rankings['boards'], fn (array $board) => $board['entries'] !== []));
    $towers = [0 => ['n' => 3, 'block' => 'create_brass_casing', 'class' => 'r1'], 1 => ['n' => 2, 'block' => 'create_andesite_casing', 'class' => 'r2'], 2 => ['n' => 1, 'block' => 'create_copper_casing', 'class' => 'r3']];
@endphp

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/home-motion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/badges.css') }}">
    @if ($contract)<link rel="stylesheet" href="{{ asset('css/pages/contract-block.css') }}">@endif
    {{-- Before the first paint, so the CSS load entrance never shows the page drawn and then hidden. --}}
    <script>if (!matchMedia('(prefers-reduced-motion: reduce)').matches) document.documentElement.classList.add('motion-ok');</script>
    {{-- The hero still of the theme the head script picked (x-themeScript runs first): only that one is fetched. --}}
    <script>
        (function (scene, sizes) {
            var t = document.documentElement.dataset.theme === 'light' ? 'light' : 'dark';
            [['wide', sizes, '(min-width: 861px)'], ['tall', '100vw', '(max-width: 860px)']].forEach(function (l) {
                var link = document.createElement('link');
                link.rel = 'preload'; link.as = 'image'; link.setAttribute('imagesrcset', scene[l[0]][t]); link.setAttribute('imagesizes', l[1]); link.media = l[2]; link.setAttribute('fetchpriority', 'high');
                document.head.appendChild(link);
            });
        })(@json($current), @json($heroSizes));
    </script>
@endsection

@section('content')
    <section class="home-hero ui-scene" data-hero data-scenes="{{ json_encode($sceneData) }}" data-widths="{{ json_encode($heroWidths) }}" data-version="{{ $heroVersion }}">
        <div class="home-hero__media">
            {{-- srcsets are set by the script below from the theme, so the other theme's still is never fetched --}}
            <picture>
                <source media="(max-width: 860px)" sizes="100vw" data-hero-tall>
                <img class="home-hero__img" sizes="{{ $heroSizes }}" alt="{{ __('home.hero.alt') }}" width="1920" height="800" fetchpriority="high" data-hero-img>
            </picture>
            <script>
                (function (scene) {
                    var t = document.documentElement.dataset.theme === 'light' ? 'light' : 'dark';
                    var media = document.currentScript.previousElementSibling;
                    media.querySelector('[data-hero-tall]').srcset = scene.tall[t];
                    var img = media.querySelector('[data-hero-img]');
                    img.srcset = scene.wide[t];
                    img.src = scene.wide[t].split(' ')[0];
                })(@json($current));
            </script>
            <noscript><img class="home-hero__img" src="{{ $heroBase($scene, 'dark') }}/wide-{{ $heroWidths['wide'][0] }}.webp{{ $heroVersion }}" srcset="{{ $heroSrcset($scene, 'wide', 'dark') }}" sizes="{{ $heroSizes }}" alt="{{ __('home.hero.alt') }}" width="1920" height="800"></noscript>
            {{-- the loop is chosen and started by resources/js/home.ts (layout, screen size, codec), never with reduced motion --}}
            <video class="home-hero__video" muted loop playsinline preload="none" aria-hidden="true" data-hero-video></video>
        </div>
        <div class="ui-wrap home-hero__copy">
            <x-ui.eyebrow>{{ __('home.hero.eyebrow', ['season' => $stats['season']]) }}</x-ui.eyebrow>
            <h1 class="ui-h1">{{ __('home.hero.title') }} <em>{{ __('home.hero.title_accent') }}</em></h1>
            <p>{{ __('home.hero.lead', ['mods' => $stats['mods']]) }}</p>
            <div class="home-hero__ctas">
                <x-ui.button :href="route('play')">{{ __('home.hero.download') }}</x-ui.button>
                <x-ui.button :href="config('site.discord_url')" variant="ghost">{{ __('home.hero.discord') }}</x-ui.button>
            </div>
            @if (config('site.private_beta'))
                <p class="home-hero__beta">{{ __('home.hero.private_beta') }} <a href="{{ route('play') }}">{{ __('home.hero.private_beta_how') }}</a></p>
            @endif
            @if ($stats['online'] !== null)
                <p class="home-hero__live"><i></i>{{ trans_choice('home.hero.online', $stats['online'], ['count' => $stats['online']]) }}</p>
            @endif
        </div>
        @if (count($heroScenes) > 1)
            <div class="home-hero__scene">
                <span data-hero-name>{{ __('home.hero.scenes.' . $scene) }}</span>
                <button type="button" data-hero-next>{{ __('home.hero.another') }}</button>
            </div>
        @endif
    </section>

    <div class="ui-wrap">
        <section class="home-stats" aria-label="{{ __('home.stats.label') }}">
            <x-ui.stat-tile iso="mods" :label="__('home.stats.mods')" :value="$stats['mods']" :unit="__('home.stats.mods_unit')" />
            <x-ui.stat-tile iso="stages" :label="trans_choice('home.stats.stages', $stats['stages'])" :value="$stats['stages']" :unit="trans_choice('home.stats.stages_unit', $stats['milestones'], ['count' => $stats['milestones']])" />
            <x-ui.stat-tile iso="online" :label="__('home.stats.online')" :value="$stats['online'] ?? '–'" :unit="$stats['online'] === null ? __('home.stats.online_unknown') : __('home.stats.online_unit')" />
            <x-ui.stat-tile iso="season" :label="__('home.stats.season')" :value="$stats['season']" :unit="__('home.stats.season_unit')" />
        </section>
    </div>

    @if ($contract)
        <x-contract-block :board="$contract" />
    @endif

    <section class="ui-sec ui-band">
        <div class="ui-wrap home-why">
            <div>
                <x-ui.eyebrow>{{ __('home.why.eyebrow') }}</x-ui.eyebrow>
                <h2 class="home-why__title">{{ __('home.why.title') }} <span>{{ __('home.why.title_accent') }}</span></h2>
                <p class="home-why__lead">{{ __('home.why.lead') }}</p>
            </div>
            <div class="home-why__pillars">
                <x-ui.panel class="home-pillar">
                    <x-ui.hex as="span" size="lg"><x-ui.iso-icon name="mods" /></x-ui.hex>
                    <h3 class="ui-h3">{{ __('home.why.progression_title', ['mods' => $stats['mods']]) }}</h3>
                    <p>{{ trans_choice('home.why.progression', $stats['stages'], ['count' => $stats['stages']]) }}</p>
                </x-ui.panel>
                <x-ui.panel class="home-pillar">
                    <x-ui.hex as="span" size="lg"><img src="{{ asset('images/ui/arffornia_space_elevator.png') }}" alt=""></x-ui.hex>
                    <h3 class="ui-h3">{{ __('home.why.deliveries_title') }}</h3>
                    <p>{{ __('home.why.deliveries') }}</p>
                </x-ui.panel>
                <x-ui.panel class="home-pillar">
                    <x-ui.hex as="span" size="lg"><img src="{{ asset('images/ui/arffornia_smelter_controller.png') }}" alt=""></x-ui.hex>
                    <h3 class="ui-h3">{{ __('home.why.machines_title') }}</h3>
                    <p>{{ __('home.why.machines') }}</p>
                </x-ui.panel>
                <x-ui.panel lines class="home-pillar">
                    <x-ui.hex as="span" size="lg"><x-ui.iso-icon name="online" /></x-ui.hex>
                    <h3 class="ui-h3">{{ __('home.why.friends_title') }}</h3>
                    <p>{{ __('home.why.friends') }}</p>
                </x-ui.panel>
            </div>
        </div>
    </section>

    <section class="ui-sec">
        <div class="ui-wrap">
            <x-ui.section-head :eyebrow="__('home.tree.eyebrow')" :title="__('home.tree.title')" :lead="__('home.tree.lead')"
                :more-href="$treeUrl" :more-label="__('home.tree.open')" />
            <x-ui.panel class="home-tree">
                @if ($stages !== [])
                    <ol class="home-tree__stages">
                        @foreach ($stages as $stage)
                            <li>
                                <h3 class="ui-h3">{{ __('home.tree.stage', ['number' => $stage['number']]) }}</h3>
                                <p class="home-tree__total">{{ trans_choice('home.tree.stage_milestones', $stage['milestones'], ['count' => $stage['milestones']]) }}</p>
                                <ul>
                                    @foreach ($stage['first'] as $title)
                                        <li>{{ $title }}</li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ol>
                @endif
                <div class="home-tree__counts">
                    <div><b>{{ $stats['graphs'] }}</b><span>{{ trans_choice('home.tree.graphs', $stats['graphs']) }}</span></div>
                    <div><b>{{ $stats['milestones'] }}</b><span>{{ trans_choice('home.tree.milestones', $stats['milestones']) }}</span></div>
                    <div><b>{{ $stats['stages'] }}</b><span>{{ trans_choice('home.tree.stages', $stats['stages']) }}</span></div>
                    <div><b>{{ $stats['mods'] }}</b><span>{{ __('home.tree.mods') }}</span></div>
                </div>
            </x-ui.panel>
        </div>
    </section>

    <section class="ui-sec">
        <div class="ui-wrap">
            <x-ui.section-head :eyebrow="__('home.mods.eyebrow')" :title="__('home.mods.title')"
                :more-href="route('mods')" :more-label="__('home.mods.more', ['count' => $stats['mods']])" />
            <div class="home-featured">
                @foreach ($featuredMods as $mod)
                    <x-ui.panel as="a" href="{{ route('mods') }}#mod-{{ $mod['id'] }}" class="home-fmod">
                        <img src="{{ asset($mod['logo']) }}" alt="" width="64" height="64" loading="lazy">
                        <b>{{ $mod['name'] }}</b>
                        <span>{{ $mod['description'] }}</span>
                    </x-ui.panel>
                @endforeach
            </div>
            <div class="home-morelink"><x-ui.button :href="route('mods')" variant="ghost">{{ __('home.mods.all', ['count' => $stats['mods']]) }}</x-ui.button></div>
        </div>
    </section>

    @if ($news !== [])
        <section class="ui-sec">
            <div class="ui-wrap">
                <x-ui.section-head :eyebrow="__('home.news.eyebrow')" :title="__('home.news.title')"
                    :more-href="url('/news')" :more-label="__('home.news.more')" />
                <div @class(['home-news', 'home-news--single' => count($news) === 1])>
                    @foreach ($news as $index => $post)
                        <a @class(['ui-panel', 'home-post', 'home-post--big' => $index === 0, 'home-post--small' => $index > 0]) href="{{ $post['url'] }}">
                            <div class="home-post__img" style="background-image: url('{{ $post['image'] }}')"></div>
                            <div class="home-post__body">
                                <div class="home-post__meta"><b>{{ __('home.news.label') }}</b><time datetime="{{ $post['date']->toDateString() }}">{{ $post['date']->locale(app()->getLocale())->isoFormat('D MMM YYYY') }}</time></div>
                                <h3 class="ui-h3">{{ $post['title'] }}</h3>
                                <p>{{ $post['excerpt'] }}</p>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="ui-sec ui-band">
        <div class="ui-wrap">
            <x-ui.section-head :eyebrow="__('home.hall.eyebrow')" :title="__('home.hall.title')" :lead="__('home.hall.privacy')" />
            <div class="home-halls">
                <x-ui.panel class="home-podium" data-podium aria-roledescription="carousel" aria-labelledby="podium-title">
                    @if ($boards === [])
                        <p class="home-empty">{{ __('home.hall.empty') }}</p>
                    @else
                        <div class="home-podium__head">
                            <div class="home-podium__titles">
                                <h3 class="ui-h3" id="podium-title" data-podium-title aria-live="polite">{{ __('home.hall.boards.' . $boards[0]['key']) }}</h3>
                                @if (in_array('achievements', array_column($boards, 'key'), true))
                                    {{-- Shown with the achievements board only (home.ts); a link to the full scoreboard. --}}
                                    <a class="home-podium__more ui-eyebrow" href="{{ route('badges.scoreboard') }}" data-podium-link="achievements" @if ($boards[0]['key'] !== 'achievements') hidden @endif>{{ __('home.hall.scoreboard') }} →</a>
                                @endif
                            </div>
                            @if (count($boards) > 1)
                                <div class="home-podium__nav">
                                    <x-ui.hex size="sm" data-podium-prev aria-label="{{ __('home.hall.previous') }}">‹</x-ui.hex>
                                    <div class="home-podium__dots">
                                        @foreach ($boards as $index => $board)
                                            <button type="button" @class(['home-dot', 'is-on' => $index === 0]) data-podium-dot="{{ $index }}"
                                                aria-label="{{ __('home.hall.boards.' . $board['key']) }}" aria-pressed="{{ $index === 0 ? 'true' : 'false' }}"></button>
                                        @endforeach
                                    </div>
                                    <x-ui.hex size="sm" data-podium-next aria-label="{{ __('home.hall.next') }}">›</x-ui.hex>
                                    <x-ui.hex size="sm" class="home-podium__pause" data-podium-pause aria-pressed="false" aria-label="{{ __('home.hall.pause') }}">
                                        <svg viewBox="0 0 12 12" aria-hidden="true"><path class="home-podium__bars" d="M3 2h2v8H3zM7 2h2v8H7z"/><path class="home-podium__play" d="M3 2l7 4-7 4z"/></svg>
                                    </x-ui.hex>
                                </div>
                            @endif
                        </div>
                        <div class="home-podium__stage">
                            @foreach ($boards as $index => $board)
                                <div @class(['home-slide', 'is-on' => $index === 0]) data-podium-slide data-board="{{ $board['key'] }}"
                                    data-title="{{ __('home.hall.boards.' . $board['key']) }}" @if ($index !== 0) hidden @endif>
                                    @foreach ([1, 0, 2] as $rank)
                                        @php($entry = $board['entries'][$rank] ?? null)
                                        @if ($entry)
                                            @php($tower = $towers[$rank])
                                            <div class="home-pl {{ $tower['class'] }}" style="--n: {{ $tower['n'] }}" data-rank="{{ $rank + 1 }}">
                                                <div class="home-pl__tower">
                                                    <i class="home-pl__beam"></i><i class="home-pl__pool"></i>
                                                    @for ($i = 0; $i < $tower['n']; $i++)
                                                        <img class="home-pl__block" style="--i: {{ $i }}" src="{{ asset('images/ui/' . $tower['block'] . '.png') }}" alt="">
                                                    @endfor
                                                    <x-ui.mc-player class="home-pl__skin" pose="body" :uuid="$entry['uuid'] ?? null" :name="$entry['name']" />
                                                </div>
                                                <a class="home-pl__plate" href="{{ url('/profile/' . rawurlencode($entry['name'])) }}">
                                                    <x-ui.hex as="span" size="sm" :on="$rank === 0" aria-label="{{ __('home.hall.rank', ['rank' => $rank + 1]) }}">{{ $rank + 1 }}</x-ui.hex>
                                                    <span><b data-podium-name>{{ $entry['name'] }}</b><small>{{ trans_choice('home.hall.units.' . $board['key'], $entry['value'], ['count' => number_format($entry['value'], 0, __('common.number.decimal'), __('common.number.thousands'))]) }}</small>
                                                        @if (! empty($entry['badges']))
                                                            <span class="home-pl__badges">
                                                                @foreach ($entry['badges'] as $badge)
                                                                    @php($badgeName = $badge['name'][app()->getLocale()] ?? $badge['name']['en'])
                                                                    <x-badge :badge="['tier' => $badge['tier'], 'icon' => $badge['icon'], 'name' => $badgeName, 'earned' => true, 'masked' => false]" size="xs" title="{{ $badgeName }}" />
                                                                @endforeach
                                                            </span>
                                                        @endif
                                                    </span>
                                                </a>
                                            </div>
                                        @else
                                            @php($tower = $towers[$rank])
                                            <div class="home-pl home-pl--free {{ $tower['class'] }}" style="--n: {{ $tower['n'] }}" data-rank="{{ $rank + 1 }}" data-free>
                                                <div class="home-pl__tower" aria-hidden="true">
                                                    @for ($i = 0; $i < $tower['n']; $i++)
                                                        <img class="home-pl__block" style="--i: {{ $i }}" src="{{ asset('images/ui/' . $tower['block'] . '.png') }}" alt="">
                                                    @endfor
                                                </div>
                                                <div class="home-pl__plate">
                                                    <x-ui.hex as="span" size="sm" aria-label="{{ __('home.hall.rank', ['rank' => $rank + 1]) }}">{{ $rank + 1 }}</x-ui.hex>
                                                    <span><b>{{ __('home.hall.free') }}</b><small>{{ __('home.hall.free_hint') }}</small></span>
                                                </div>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-ui.panel>

                <x-ui.panel class="home-streaks">
                    <div class="home-streaks__head"><h3 class="ui-h3">{{ __('home.hall.streaks_title') }}</h3><small>{{ __('home.hall.streaks_unit') }}</small></div>
                    @forelse ($rankings['streaks'] as $index => $entry)
                        <a class="home-streak" href="{{ url('/profile/' . rawurlencode($entry['name'])) }}">
                            <span class="home-streak__rank">{{ $index + 1 }}</span>
                            <x-ui.mc-player :uuid="$entry['uuid'] ?? null" :name="$entry['name']" />
                            <span class="home-streak__who">
                                <b>{{ $entry['name'] }}</b><small>{{ $entry['team'] ?? __('home.hall.solo') }}</small>
                            </span>
                            <span class="home-streak__days" title="{{ trans_choice('home.hall.days', $entry['value'], ['count' => $entry['value']]) }}"><x-ui.px-icon name="flame" /><span aria-hidden="true">{{ $entry['value'] }}</span><span class="ui-visually-hidden">{{ trans_choice('home.hall.days', $entry['value'], ['count' => $entry['value']]) }}</span></span>
                        </a>
                    @empty
                        <p class="home-empty">{{ __('home.hall.streaks_empty') }}</p>
                    @endforelse
                </x-ui.panel>
            </div>

            <x-ui.panel lines class="home-hi">
                <div>
                    <h2 class="ui-h2">{{ __('home.hi.title') }}</h2>
                    <p>{{ __('home.hi.text') }}</p>
                </div>
                <x-ui.button :href="config('site.discord_url')">{{ __('home.hero.discord') }}</x-ui.button>
            </x-ui.panel>
        </div>
    </section>
@endsection

@section('script')
    @vite(['resources/js/home.ts'])
@endsection
