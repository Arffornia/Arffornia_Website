@extends('layout')

@section('title', __('wardrobe.refund.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/shop.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page">
        <x-ui.page-head :eyebrow="__('wardrobe.title')" :title="__('wardrobe.refund.title')" />

        <x-cosmetic-confirm :cosmetic="$cosmetic" :rows="[__('wardrobe.refund.back') => $pricePaid, __('shop.buy.balance') => $balance, __('wardrobe.refund.after') => $balance + $pricePaid]">
            <p class="shop-confirm__note"><x-refund-until :until="$until" /> {{ __('wardrobe.refund.what') }}</p>
            <div class="shop-confirm__acts">
                <form action="{{ route('wardrobe.refund', $cosmetic->key) }}" method="POST">
                    @csrf
                    <input type="hidden" name="purchase" value="{{ $purchase }}">
                    <x-ui.button type="submit">{{ __('wardrobe.refund.confirm') }}</x-ui.button>
                </form>
                <x-ui.button :href="route('wardrobe')" variant="ghost">{{ __('wardrobe.refund.keep') }}</x-ui.button>
            </div>
        </x-cosmetic-confirm>
    </div>
@endsection
