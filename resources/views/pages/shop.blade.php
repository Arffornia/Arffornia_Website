@extends('layout')

@section('title', __('shop.eyebrow'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/shop.css') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page shop-wrapper">
        <x-ui.page-head :eyebrow="__('shop.eyebrow')" :title="__('shop.title')" :lead="__('shop.lead')">
            @auth
                <x-ui.button :href="route('wardrobe')" variant="ghost" size="sm" class="shop-wardrobe">{{ __('wardrobe.title') }}</x-ui.button>
            @endauth
        </x-ui.page-head>

        @if ($families !== [])
            @php($onSale = collect($families)->flatten(1)->countBy(fn (array $cosmetic) => $cosmetic['for_sale'] ? 'yes' : 'no'))
            <x-ui.panel class="shop-notice" data-shop-notice>
                <x-ui.px-icon name="clock" />
                <div>
                    @if ($onSale->has('no'))
                        <h2 class="ui-h3">{{ $onSale->has('yes') ? __('shop.partly_soon_title') : __('shop.soon_title') }}</h2>
                        <p>{{ $onSale->has('yes') ? __('shop.partly_soon_text') : __('shop.soon_text') }}</p>
                    @endif
                    <p>{{ __('shop.earn') }}</p>
                </div>
            </x-ui.panel>

            <div class="shop-families" data-shop-cosmetics>
                @foreach ($families as $family => $cosmetics)
                    <section class="shop-family shop-family--{{ $family }}">
                        <h2 class="ui-h3">{{ __('shop.families.' . $family) }}</h2>
                        <div class="shop-family__items">
                            @foreach ($cosmetics as $cosmetic)
                                <x-shop-cosmetic :cosmetic="$cosmetic" :owned="in_array($cosmetic['key'], $ownedKeys, true)" />
                            @endforeach
                        </div>
                    </section>
                @endforeach
                <p class="shop-plan">{{ __('shop.plan_text') }}</p>
            </div>
        @endif

        <x-shop-money :report="$moneyReport" />

        <div @class(['shop-content-container', 'shop-content-container--crates-only' => ! $hasItems])>
            <div class="shop">
                @if ($newestItems->isNotEmpty())
                <section class="shop-section">
                    <h2 class="section-title ui-h3">{{ __('shop.items') }}</h2>
                    <div class="items-container">
                        @foreach ($newestItems as $item)
                            <button type="button" class="ui-panel shop-item" data-item-id="{{ $item->id }}" title="{{ $item->name }}">
                                <span class="item-container">
                                    <img class="item-icon" src="{{ $item->img_url }}" alt="" loading="lazy" />
                                    <span class="item-title">{{ $item->name }}</span>
                                    <span class="item-price"><x-arffs :value="$item->real_price" /></span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                </section>
                @endif

                @if ($saleItems->isNotEmpty())
                <section class="shop-section">
                    <h2 class="section-title ui-h3">{{ __('shop.deals') }}</h2>
                    <div class="items-container">
                        @foreach ($saleItems as $item)
                            <button type="button" class="ui-panel shop-item" data-item-id="{{ $item->id }}" title="{{ $item->name }}">
                                <span class="item-container">
                                    <img class="item-icon" src="{{ $item->img_url }}" alt="" loading="lazy" />
                                    <span class="item-title">{{ $item->name }}</span>
                                    <span class="item-price"><s class="item-price-sale"><x-number :value="$item->real_price" /></s> <x-arffs :value="$item->promo_price" /></span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                </section>
                @endif

                @if ($bestSellerItems->isNotEmpty())
                <section class="shop-section">
                    <h2 class="section-title ui-h3">{{ __('shop.best_sellers') }}</h2>
                    <div class="items-container">
                        @foreach ($bestSellerItems as $item)
                            <button type="button" class="ui-panel shop-item" data-item-id="{{ $item->id }}" title="{{ $item->name }}">
                                <span class="item-container">
                                    <img class="item-icon" src="{{ $item->img_url }}" alt="" loading="lazy" />
                                    <span class="item-title">{{ $item->name }}</span>
                                    <span class="item-price"><x-arffs :value="$item->real_price" /></span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                </section>
                @endif

                <x-ui.panel as="section" lines class="shop-section crates">
                    <h2 class="section-title ui-h3">{{ __('shop.crates.title') }}</h2>
                    <p class="crates-intro">{{ __('shop.crates.intro') }}</p>
                    <div class="crates-container">
                        @foreach ($crates as $crate)
                            <details class="crate" data-crate-id="{{ $crate['id'] }}">
                                <summary class="crate-name"><x-ui.px-icon :name="match ($crate['id']) { 'arffornia:vote' => 'vkey', 'arffornia:legendary' => 'lkey', default => 'key' }" /><span>{{ __('crates.' . $crate['translate']) }}</span></summary>
                                @if (empty($crate['loot']))
                                    <p class="crate-empty">{{ __('shop.crates.contents_soon') }}</p>
                                @else
                                    <table class="crate-loot">
                                        <thead>
                                            <tr>
                                                <th>{{ __('shop.crates.item') }}</th>
                                                <th>{{ __('shop.crates.count') }}</th>
                                                <th>{{ __('shop.crates.odds') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($crate['loot'] as $entry)
                                                @php([$ns, $path] = explode(':', $entry['item'], 2))
                                                <tr @class(['rare' => $entry['rare']])>
                                                    <td class="crate-item">
                                                        <img src="{{ url('/icons/36/' . $ns . '/' . $path . '.png') }}" alt="" width="28" height="28" loading="lazy" />
                                                        <span>{{ \App\Services\ProfileService::itemName($entry['item']) }}</span>
                                                        @if ($entry['rare'])
                                                            <span class="crate-rare">{{ __('shop.crates.rare') }}</span>
                                                        @endif
                                                    </td>
                                                    <td>{{ $entry['min'] === $entry['max'] ? $entry['min'] : $entry['min'] . '–' . $entry['max'] }}</td>
                                                    <td>{{ rtrim(rtrim(number_format($entry['odds'], 2, '.', ''), '0'), '.') }} %</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif
                            </details>
                        @endforeach
                    </div>
                </x-ui.panel>
            </div>

            @if ($hasItems)
            <aside class="details-panel-container" aria-label="{{ __('shop.details') }}">
                <x-ui.panel lines id="item-details-panel">
                    <x-ui.eyebrow>{{ __('shop.details') }}</x-ui.eyebrow>
                    <div id="item-details-loader" class="skeleton" style="display: none;">
                        <div class="skeleton-img"></div>
                        <div class="skeleton-line heading"></div>
                        <div class="skeleton-line"></div>
                        <div class="skeleton-line"></div>
                    </div>

                    <div id="item-details-content" style="display: none;">
                        <img id="details-image" src="" alt="{{ __('shop.item_image') }}" />

                        <div class="details-header">
                            <h2 id="details-name"></h2>
                            <p id="details-price"></p>
                        </div>

                        <p id="details-description"></p>

                        <button type="button" id="buy-button" class="ui-btn ui-btn--primary" data-item-id=""
                            @guest disabled title="{{ __('shop.js.login_required') }}" @endguest>
                            {{ __('shop.purchase') }}
                        </button>
                    </div>
                </x-ui.panel>
            </aside>
            @endif
        </div>
    </div>
@endsection

@if ($hasItems)
@section('script')
    <script>
        window.AppData = {
            csrfToken: "{{ csrf_token() }}",
            baseUrl: "{{ url('/') }}",
            isAuth: {{ auth()->check() ? 'true' : 'false' }},
            itemIds: @json($newestItems->pluck('id')),
            initialItemId: {{ $initialItemId ?? 'null' }},
            i18n: @json([...__('shop.js'), 'arffs' => __('shop.arffs')])
        };
    </script>
    @vite(['resources/js/shop.js'])
@endsection
@endif
