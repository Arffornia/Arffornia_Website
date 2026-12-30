@extends('layout')

@section('title', __('shop.buy.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/shop.css') }}">
@endsection

@php
    $left = $balance - $offer->price;
    $rows = [__('shop.buy.price') => $offer->price, __('shop.buy.balance') => $balance];
    $rows[$left < 0 ? __('shop.buy.missing') : __('shop.buy.left')] = abs($left);
    $isPayable = $lockedReason === null && $left >= 0;
    $isWearable = in_array($cosmetic->slot, \App\Models\Cosmetic::PLAYER_SLOTS, true);
    $hours = ['hours' => \App\Cosmetics\Wardrobe::UNDO_WINDOW_HOURS];
@endphp

@section('content')
    <div class="ui-wrap ui-page">
        <x-ui.page-head :eyebrow="__('shop.eyebrow')" :title="$isPayable ? __('shop.buy.title') : __('shop.buy.title_refused')" />

        <x-cosmetic-confirm :cosmetic="$cosmetic" :rows="$rows">
            @if ($lockedReason !== null)
                <p class="shop-confirm__note" data-buy-refused>{{ $lockedReason }}</p>
            @elseif ($left < 0)
                <p class="shop-confirm__note" data-buy-refused>{{ __('shop.buy.insufficient') }} {{ __('shop.earn') }}</p>
            @else
                <p class="shop-confirm__note">{{ $isWearable ? __('shop.buy.then_wear') : __('shop.buy.then_team') }}
                    @if ($isRefundUsed)
                        {{ __('shop.buy.final') }}
                    @else
                        {{ $isWearable ? __('shop.buy.refundable', $hours) : __('shop.buy.refundable_team', $hours) }}
                    @endif
                </p>
            @endif
            <div class="shop-confirm__acts">
                @if ($isPayable)
                    <form action="{{ route('shop.cosmetic.buy', $cosmetic->key) }}" method="POST">
                        @csrf
                        <input type="hidden" name="price" value="{{ $offer->price }}">
                        <input type="hidden" name="purchase" value="{{ $offer->purchase }}">
                        <x-ui.button type="submit">{{ __('shop.buy.confirm') }}</x-ui.button>
                    </form>
                @endif
                <x-ui.button :href="url('/shop')" variant="ghost">{{ __('shop.buy.back') }}</x-ui.button>
            </div>
        </x-cosmetic-confirm>
    </div>
@endsection
