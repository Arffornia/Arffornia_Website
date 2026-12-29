{{-- Why the currency can be bought, where the money goes, what is never sold. Figures: config/shop.php, owner only. --}}
@props(['report'])

<section class="shop-money" data-shop-money>
    <h2 class="ui-h2">{{ __('shop.money.title') }}</h2>
    <div class="shop-money__parts">
        <x-ui.panel>
            <h3 class="ui-h3">{{ __('shop.money.buy_title') }}</h3>
            <p>{{ app(\App\Payments\Payments::class)->enabled() ? __('shop.money.buy_open') : __('shop.money.buy_later') }}</p>
        </x-ui.panel>
        <x-ui.panel>
            <h3 class="ui-h3">{{ __('shop.money.use_title') }}</h3>
            <p>{{ __('shop.money.use_text') }}</p>
        </x-ui.panel>
        <x-ui.panel>
            <h3 class="ui-h3">{{ __('shop.money.never_title') }}</h3>
            <ul>
                @foreach (__('shop.money.never') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
        </x-ui.panel>
    </div>
    @if ($report !== null)
        <x-ui.panel class="shop-money__report" data-shop-money-report>
            <h3 class="ui-h3">{{ __('shop.money.report', ['month' => \Illuminate\Support\Carbon::parse($report['month'] . '-01')->locale(app()->getLocale())->translatedFormat('F Y')]) }}</h3>
            <dl>
                @foreach ($report['costs'] as $cost => $amount)
                    <div><dt>{{ __('shop.money.costs.' . $cost) }}</dt><dd>{{ __('shop.money.amount', ['amount' => number_format($amount, 2, __('common.number.decimal'), __('common.number.thousands'))]) }}</dd></div>
                @endforeach
                @if ($report['received'] !== null)
                    <div><dt>{{ __('shop.money.received') }}</dt><dd>{{ __('shop.money.amount', ['amount' => number_format($report['received'], 2, __('common.number.decimal'), __('common.number.thousands'))]) }}</dd></div>
                @endif
            </dl>
        </x-ui.panel>
    @endif
</section>
