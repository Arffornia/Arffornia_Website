@extends('layout')

@section('title', __('payments.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/shop-arffs.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page arffs-page">
        <x-ui.page-head :eyebrow="__('payments.eyebrow')" :title="__('payments.title')" :lead="__('payments.lead')" />

        @unless ($enabled)
            <p class="ui-empty arffs-closed">{{ __('payments.closed') }}</p>
        @endunless

        <div class="arffs-grid">
            @foreach ($products as $key => $product)
                <x-ui.panel as="section" lines class="arffs-pack">
                    <h2 class="ui-h3">{{ __('payments.products.' . $key) }}</h2>
                    <p class="arffs-pack__arffs">{{ __('payments.arffs', ['arffs' => number_format($product['arffs'], 0, __('common.number.decimal'), __('common.number.thousands'))]) }}</p>
                    <p class="arffs-pack__price">{{ __('payments.price', ['price' => number_format($product['price_cents'] / 100, 2, __('common.number.decimal'), __('common.number.thousands'))]) }} <span>{{ __('payments.vat_included') }}</span></p>
                    <p class="arffs-pack__days">{{ __('payments.per_day', ['days' => max(1, (int) round($product['arffs'] / 450))]) }}</p>
                    @if ($product['type'] === 'supporter')
                        <p class="arffs-pack__note">{{ __('payments.supporter_note') }}</p>
                    @endif
                    @if ($enabled)
                        @auth
                            <form method="POST" action="{{ route('shop.checkout', ['product' => $key]) }}" class="arffs-pack__form">
                                @csrf
                                <label class="arffs-pack__waiver">
                                    <input type="checkbox" name="waiver" value="1" required>
                                    <span>{{ __('payments.waiver') }}</span>
                                </label>
                                <x-ui.button type="submit">{{ __('payments.buy') }}</x-ui.button>
                            </form>
                        @else
                            <x-ui.button :href="route('login')" variant="ghost">{{ __('payments.login') }}</x-ui.button>
                        @endauth
                    @endif
                </x-ui.panel>
            @endforeach
        </div>

        <p class="arffs-cap">{{ __('payments.cap', ['cap' => intdiv($capCents, 100)]) }}</p>

        @auth
            <x-ui.panel as="section" class="arffs-history">
                <h2 class="ui-h3">{{ __('payments.history') }}</h2>
                @if ($purchases->isEmpty())
                    <p class="ui-empty">{{ __('payments.history_empty') }}</p>
                @else
                    <div class="ui-table-wrap">
                        <table class="ui-table">
                            <thead>
                                <tr>
                                    <th>{{ __('payments.history_date') }}</th>
                                    <th>{{ __('payments.history_product') }}</th>
                                    <th>{{ __('payments.history_amount') }}</th>
                                    <th>{{ __('payments.history_status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($purchases as $purchase)
                                    <tr>
                                        <td>{{ $purchase->created_at->format('Y-m-d') }}</td>
                                        <td>{{ __('payments.products.' . $purchase->product) }}</td>
                                        <td>{{ __('payments.price', ['price' => number_format($purchase->amount_cents / 100, 2, __('common.number.decimal'), __('common.number.thousands'))]) }}</td>
                                        <td>{{ __('payments.status.' . $purchase->status) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panel>
        @endauth
    </div>
@endsection
