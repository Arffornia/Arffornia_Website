{{-- The weekly contract on the home page and /contract (spec 033). $board is ContractBoard::block(). --}}
@props(['board'])

@php
    $contract = $board['contract'];
    $locale = app()->getLocale();
    $text = fn (array $texts) => $texts[$locale] ?? $texts['en'];
    $icon = fn (string $item) => \App\Services\ProfileService::iconUrl($item);
    $clock = fn (string $time) => $locale === 'fr' ? (int) $time . ' h' : date('g a', strtotime($time));
    $day = fn ($date) => $date->locale($locale)->isoFormat('dddd D MMMM');
    $opensAt = $clock(config('contracts.opens_at'));
    $liftsAt = $clock(config('contracts.lifts_at'));
    $isDone = $contract?->status === \App\Models\OrbitalContract::STATUS_COMPLETED;
    $next = ['name' => $text($board['nextName']), 'date' => $day($board['nextOpening']), 'time' => $opensAt];
@endphp
<section class="ui-sec contract" aria-labelledby="contract-title" data-contract="{{ $contract->status ?? 'none' }}">
    <div class="ui-wrap">
        @if ($contract === null)
            <x-ui.panel lines class="contract__empty">
                <x-ui.eyebrow>{{ __('contract.eyebrow') }}</x-ui.eyebrow>
                <h2 class="ui-h2" id="contract-title">{{ __('contract.empty') }}</h2>
                <p>{{ __('contract.empty_text') }}</p>
                <p>{{ __('contract.next_sure', $next) }}</p>
            </x-ui.panel>
        @else
            <x-ui.section-head id="contract-title" :eyebrow="__('contract.eyebrow')" :title="$text($contract->name)" :lead="$text($contract->brief)" />
            <div class="contract__grid">
                <x-ui.panel class="contract__goal">
                    <div class="contract__task">
                        <span class="contract__icon"><img src="{{ $icon($contract->icon) }}" alt="" width="56" height="56"></span>
                        <div><span class="contract__label">{{ __('contract.one_share') }}</span><b>{{ $text($contract->task) }}</b></div>
                    </div>
                    <p class="contract__how">{{ __('contract.how') }}</p>
                    <x-ui.progress :current="min($contract->delivered, $contract->goal)" :max="$contract->goal" :label="__('contract.progress')"
                        :value="__('contract.reading', ['current' => min($contract->delivered, $contract->goal), 'max' => $contract->goal])" />
                    @if ($isDone)
                        <p class="contract__state"><b><x-ui.px-icon name="check" />{{ __('contract.done') }}</b></p>
                    @elseif ($board['finishesAt'] !== null)
                        <p class="contract__state"><b><x-ui.px-icon name="check" />{{ __('contract.' . ($board['isExtraWeek'] ? 'covered_extra' : 'covered'), ['date' => $day($board['finishesAt']), 'time' => $clock($board['finishesAt']->format('H:i'))]) }}</b></p>
                    @else
                        <p class="contract__state">{{ __('contract.' . ($board['isExtraWeek'] ? 'ends_extra' : 'ends'), ['date' => $day($board['nextOpening']), 'time' => $opensAt]) }}<br>{{ trans_choice('contract.players', $board['players']) }}</p>
                    @endif
                    @if ($contract->isCovered() && ! $board['viewerCrates'])<p class="contract__state">{{ __('contract.done_text') }}</p>@endif
                    @if ($board['viewerCrates'] !== null && ($board['viewerCrates'] > 0 || ! $contract->isCovered()))
                        <p class="contract__mine" data-contract-mine="{{ $board['viewerCrates'] }}"><b>{{ __('contract.mine') }}</b>
                            <span>
                                @if ($board['viewerCrates'] === 0) {{ __('contract.mine_none') }}
                                @elseif ($board['viewerPaid']) {{ __('contract.mine_paid') }} <code>{{ __('contract.claim_command') }}</code>
                                @else {{ trans_choice('contract.mine_some', $board['viewerCrates']) }} @if (! $contract->isCovered()) {{ __('contract.mine_when', ['monday' => $day($board['nextOpening'])]) }} @endif
                                @endif
                            </span></p>
                    @endif
                </x-ui.panel>
                <x-ui.panel class="contract__reward">
                    <h3 class="ui-h3">{{ __('contract.reward') }}</h3>
                    <p>{{ __('contract.reward_lead') }}</p>
                    <ul>
                        @foreach ($contract->reward as $entry)
                            @if ($entry['type'] === 'currency')
                                <li><x-ui.px-icon name="star" /><span><b>{{ __('contract.arffs', ['count' => $entry['amount']]) }}</b><small>{{ __('contract.arffs_hint') }}</small></span></li>
                            @elseif ($entry['type'] === 'item')
                                <li><img src="{{ $icon($entry['item']) }}" alt="" width="36" height="36"><span><b>{{ __('contract.item', ['count' => $entry['count'], 'item' => \App\Services\ProfileService::itemName($entry['item'])]) }}</b><small>{{ __('contract.item_hint') }}</small></span></li>
                            @endif
                        @endforeach
                        @if ($contract->path_xp > 0)
                            <li><x-ui.px-icon name="tree" /><span><b>{{ __('contract.xp', ['count' => $contract->path_xp]) }}</b><small>{{ __('contract.xp_hint') }}</small></span></li>
                        @endif
                    </ul>
                </x-ui.panel>
            </div>
            @if (! $isDone)
                <dl class="contract__rules">
                    @foreach (['share', 'evening'] as $rule)
                        <div><dt>{{ __("contract.rules.{$rule}.title") }}</dt><dd>{{ __("contract.rules.{$rule}.text", ['share' => \App\Contracts\ContractRules::share($contract->goal), 'time' => $liftsAt]) }}</dd></div>
                    @endforeach
                </dl>
            @endif
            <p class="contract__next">{{ __($contract->isCovered() || $board['isExtraWeek'] ? 'contract.next_sure' : 'contract.next', $next) }}
                @if ($board['filled'] > 0) {{ trans_choice('contract.filled', $board['filled']) }} @endif</p>
        @endif
    </div>
</section>
