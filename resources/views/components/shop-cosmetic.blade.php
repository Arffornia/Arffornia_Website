{{-- A cosmetic of the shop. --}}
@props(['cosmetic', 'owned' => false])

<x-ui.panel as="article" class="shop-cosmetic" data-cosmetic="{{ $cosmetic['slot'] }}/{{ $cosmetic['id'] }}">
    <x-cosmetic-art :cosmetic="$cosmetic" />
    <div class="shop-cosmetic__body">
        <h3>{{ $cosmetic['name'] }}</h3>
        @if ($cosmetic['slot'] === 'title')
            <p class="shop-cosmetic__chat ui-dark">{{ __('shop.preview_name') }} <b>{{ $cosmetic['name'] }}</b></p>
        @elseif ($cosmetic['slot'] === 'name_colour')
            <p class="shop-cosmetic__chat ui-dark"><span class="shop-cosmetic__name--{{ $cosmetic['id'] }}">{{ __('shop.preview_name') }}</span></p>
        @endif
        <p class="shop-cosmetic__text">{{ $cosmetic['description'] }}</p>
        <div class="shop-cosmetic__foot">
            <p class="shop-cosmetic__price"><b><x-arffs :value="$cosmetic['price']" /></b><small>{{ trans_choice('shop.effort', $cosmetic['hours'], ['hours' => $cosmetic['hours']]) }}</small></p>
            @if (! $cosmetic['for_sale'])
                <span class="ui-tag">{{ __('shop.soon') }}</span>
            @elseif ($owned)
                <span class="ui-tag">{{ __('shop.owned') }}</span>
            @else
                <x-ui.button :href="route('shop.cosmetic', $cosmetic['key'])" size="sm" :aria-label="auth()->check() ? __('shop.buy.item', ['name' => $cosmetic['name']]) : __('shop.buy.sign_in_item', ['name' => $cosmetic['name']])">{{ auth()->check() ? __('shop.purchase') : __('shop.buy.sign_in') }}</x-ui.button>
            @endif
        </div>
    </div>
</x-ui.panel>
