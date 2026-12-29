{{-- A cosmetic of the shop. Without a finished model it says so instead of showing something else. --}}
@props(['cosmetic'])

<x-ui.panel as="article" class="shop-cosmetic" data-cosmetic="{{ $cosmetic['slot'] }}/{{ $cosmetic['id'] }}">
    @if (in_array($cosmetic['slot'], ['hat', 'back', 'outfit', 'pet'], true))
        <div class="shop-cosmetic__art">
            @if ($cosmetic['image'] !== null)
                <img class="shop-cosmetic__image" src="{{ $cosmetic['image'] }}" alt="" width="800" height="600" loading="lazy" />
            @else
                {{ __('shop.no_picture') }}
            @endif
        </div>
    @endif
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
            @unless ($cosmetic['for_sale'])
                <span class="ui-tag">{{ __('shop.soon') }}</span>
            @endunless
        </div>
    </div>
</x-ui.panel>
