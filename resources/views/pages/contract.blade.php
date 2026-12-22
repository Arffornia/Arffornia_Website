@extends('layout')

@section('title', __('contract.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/contract.css') }}">
@endsection

@php
    $icon = fn (string $item) => \App\Services\ProfileService::iconUrl($item);
    $itemName = fn (string $item) => \App\Services\ProfileService::itemName($item);
    $locale = app()->getLocale();
    $clock = fn (string $time) => $locale === 'fr' ? (int) $time . ' h' : date('g a', strtotime($time));
    $day = fn ($date) => $date->locale($locale)->isoFormat('dddd D MMMM');
    $isDone = $contract?->status === \App\Models\OrbitalContract::STATUS_COMPLETED;
    $liftTime = $clock(config('contracts.lifts_at'));
    $openTime = $clock(config('contracts.opens_at'));
@endphp

@section('content')
    <div class="ui-wrap ui-page contract">
        @if ($contract === null)
            <x-ui.page-head :eyebrow="__('contract.eyebrow')" :title="__('contract.empty.title')"
                :lead="__('contract.empty.text', ['date' => $day($nextOpening), 'time' => $openTime])" data-contract="none" />
        @else
            @php
                $lifted = min($contract->lifted, $contract->goal);
                $hold = min($contract->hold(), $contract->goal - $lifted);
                $left = $contract->goal - $lifted - $hold;
                $extra = $contract->delivered - $contract->goal;
                $crateGoods = __('contract.item_count', ['count' => $contract->crate_size, 'item' => $itemName($contract->item)]);
            @endphp
            <x-ui.page-head :eyebrow="__('contract.eyebrow')" :title="$contract->text('name')" :lead="$contract->text('brief')" data-contract="{{ $contract->status }}" />

            <div class="contract__top">
                <x-ui.panel as="section" class="contract__order">
                    <div class="contract__goods">
                        <span class="contract__item"><img src="{{ $icon($contract->item) }}" alt="" width="64" height="64"></span>
                        <div>
                            <span class="contract__small">{{ __('contract.asked') }}</span>
                            <b>{{ $crateGoods }}</b>
                        </div>
                        @if ($isDone)<span class="contract__done"><x-ui.px-icon name="check" />{{ __('contract.done_tag') }}</span>@endif
                    </div>

                    @if (! $isDone)<p class="contract__do">{{ __('contract.do', ['goods' => $crateGoods]) }}</p>@endif

                    <p class="contract__reading"><span>{{ __('contract.progress') }}</span><b>{{ __('contract.crates_reading', ['current' => $lifted + $hold, 'max' => $contract->goal]) }}</b></p>
                    <div @class(['contract__hold', 'contract__hold--dense' => $contract->goal > 60]) role="img" aria-label="{{ __('contract.hold_label', ['lifted' => $lifted, 'hold' => $hold, 'left' => $left]) }}">
                        @for ($crate = 0; $crate < $contract->goal; $crate++)<i @class(['is-lifted' => $crate < $lifted, 'is-hold' => $crate >= $lifted && $crate < $lifted + $hold])></i>@endfor
                    </div>
                    <ul class="contract__legend">
                        <li><i class="is-lifted"></i>{{ trans_choice('contract.legend.lifted', $lifted) }}</li>
                        @if (! $isDone)
                            <li><i class="is-hold"></i>{{ trans_choice('contract.legend.hold', $hold) }}</li>
                            <li><i></i>{{ trans_choice('contract.legend.left', $left) }}</li>
                        @endif
                    </ul>
                    @if ($extra > 0)<p class="contract__extra">{{ trans_choice('contract.extra', $extra) }}</p>@endif
                </x-ui.panel>

                <div class="contract__side">
                    @if ($viewerCrates !== null)
                        <x-ui.panel as="section" class="contract__mine" data-contract-mine="{{ $viewerCrates }}">
                            <h2 class="ui-h3">{{ __('contract.mine.title') }}</h2>
                            <p>{{ $viewerCrates === 0 ? __('contract.mine.none' . ($isDone ? '_done' : '')) : trans_choice('contract.mine.some' . ($isDone ? '_done' : ''), $viewerCrates) }}</p>
                        </x-ui.panel>
                    @endif
                    <x-ui.panel as="dl" class="contract__facts">
                        <div>
                            <dt><x-ui.px-icon name="clock" />{{ __('contract.facts.' . ($isDone ? 'last_lift' : 'next_lift')) }}</dt>
                            @if ($nextLift !== null)
                                <dd>{{ __('contract.facts.' . ($nextLift->isSameDay(now($nextLift->timezone)) ? 'today' : 'tomorrow'), ['time' => $liftTime]) }}
                                    <small>{{ $hold === 0 ? __('contract.facts.nothing_waiting') : __('contract.facts.lift_max', ['count' => \App\Contracts\ContractRules::liftCap($contract->goal)]) }}</small></dd>
                            @else
                                <dd>{{ __('contract.facts.completed') }} <small>{{ __('contract.facts.completed_on', ['date' => $day($contract->completed_at->copy()->setTimezone(config('contracts.timezone')))]) }}</small></dd>
                            @endif
                        </div>
                        <div>
                            <dt><x-ui.px-icon name="users" />{{ __('contract.facts.players') }}</dt>
                            <dd>{{ $players }} <small>{{ __('contract.facts.players_' . ($players === 0 ? 'none' : 'some')) }}</small></dd>
                        </div>
                        <div>
                            <dt><x-ui.px-icon name="scroll" />{{ __('contract.facts.next_contract') }}</dt>
                            <dd>{{ Str::ucfirst($day($nextOpening)) }} <small>{{ __('contract.facts.next_contract_' . ($isDone ? 'done' : 'open'), ['time' => $openTime]) }}</small></dd>
                        </div>
                    </x-ui.panel>
                </div>

                <section class="contract__sec contract__sec--reward" aria-labelledby="contract-reward">
                    <h2 class="ui-h2" id="contract-reward">{{ __('contract.reward.title') }}</h2>
                    <p class="contract__lead">{{ __('contract.reward.lead') }}</p>
                    <ul class="contract__rewards">
                        @foreach ($contract->reward as $entry)
                            @if ($entry['type'] === 'currency')
                                <x-ui.panel as="li"><x-ui.px-icon name="star" /><span><b>{{ __('contract.reward.arffs', ['count' => $entry['amount']]) }}</b><small>{{ __('contract.reward.arffs_hint') }}</small></span></x-ui.panel>
                            @elseif ($entry['type'] === 'item')
                                <x-ui.panel as="li"><img src="{{ $icon($entry['item']) }}" alt="" width="48" height="48"><span><b>{{ __('contract.item_count', ['count' => $entry['count'], 'item' => $itemName($entry['item'])]) }}</b><small>{{ __('contract.reward.item_hint') }}</small></span></x-ui.panel>
                            @endif
                        @endforeach
                        @if ($contract->path_xp > 0)
                            <x-ui.panel as="li"><x-ui.px-icon name="tree" /><span><b>{{ __('contract.reward.xp', ['count' => $contract->path_xp]) }}</b><small>{{ __('contract.reward.xp_hint') }}</small></span></x-ui.panel>
                        @endif
                    </ul>
                </section>
            </div>
        @endif

        <section class="contract__sec" aria-labelledby="contract-how">
            <h2 class="ui-h2" id="contract-how">{{ __('contract.how.title') }}</h2>
            <ol class="contract__steps">
                @foreach (__('contract.how.steps') as $step)
                    <li>
                        <div class="ui-numhead"><x-ui.hex as="span" aria-hidden="true">{{ $loop->iteration }}</x-ui.hex><h3 class="ui-h3">{{ $step['title'] }}</h3></div>
                        <p>{{ str_replace(':time', $liftTime, $step['text']) }}</p>
                    </li>
                @endforeach
            </ol>
            <p class="contract__note">{{ __('contract.how.note') }}</p>
        </section>

        <section class="contract__sec" aria-labelledby="contract-archive" id="archive">
            <h2 class="ui-h2" id="contract-archive">{{ __('contract.archive.title') }}</h2>
            @if ($archive->isEmpty())
                <x-ui.panel class="ui-empty"><x-ui.hex as="span"><x-ui.px-icon name="crate" /></x-ui.hex><p>{{ __('contract.archive.empty') }}</p></x-ui.panel>
            @else
                <ul class="contract__archive">
                    @foreach ($archive as $past)
                        <x-ui.panel as="li" data-contract-past="{{ $past->id }}">
                            <img src="{{ $icon($past->item) }}" alt="" width="40" height="40" loading="lazy">
                            <div>
                                <h3 class="ui-h3">{{ $past->text('name') }}</h3>
                                <p>{{ $itemName($past->item) }} · {{ trans_choice('contract.archive.crates', $past->delivered) }} · {{ trans_choice('contract.archive.players', (int) $past->players_count) }}</p>
                            </div>
                            <time datetime="{{ $past->completed_at->toDateString() }}">{{ $past->completed_at->copy()->setTimezone(config('contracts.timezone'))->locale($locale)->isoFormat('D MMM YYYY') }}</time>
                        </x-ui.panel>
                    @endforeach
                </ul>
                @if ($archive->hasPages())
                    <nav class="contract__pages" aria-label="{{ __('contract.archive.pages') }}">
                        @if (! $archive->onFirstPage())<x-ui.button :href="$archive->previousPageUrl() . '#archive'" variant="ghost" size="sm">← {{ __('contract.archive.newer') }}</x-ui.button>@endif
                        @if ($archive->hasMorePages())<x-ui.button :href="$archive->nextPageUrl() . '#archive'" variant="ghost" size="sm">{{ __('contract.archive.older') }} →</x-ui.button>@endif
                    </nav>
                @endif
            @endif
        </section>
    </div>
@endsection
