{{-- The picture of a cosmetic that has a 3D model; without a finished one it says so instead of showing something else. --}}
@props(['cosmetic'])

@if (in_array($cosmetic['slot'], ['hat', 'back', 'outfit', 'pet'], true))
    <div class="shop-cosmetic__art">
        @if ($cosmetic['image'] !== null)
            <img class="shop-cosmetic__image" src="{{ $cosmetic['image'] }}" alt="" width="800" height="600" loading="lazy" />
        @else
            {{ __('shop.no_picture') }}
        @endif
    </div>
@endif
