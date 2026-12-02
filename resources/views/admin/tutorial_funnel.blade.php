@extends('admin.layout')

@section('title', __('tutorial_funnel.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/progression-stats.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/tutorial-funnel.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page ui-admin-page progression-stats tutorial-funnel">
        <x-admin.head :title="__('tutorial_funnel.title')" :lead="__('tutorial_funnel.lead')" />

        @if ($funnel === null)
            <x-ui.panel>
                <div class="ui-empty">
                    <x-ui.hex as="span"><x-ui.px-icon name="users" /></x-ui.hex>
                    <p class="ps-empty__title">{{ __('tutorial_funnel.empty_title') }}</p>
                    <p>{{ __('tutorial_funnel.empty') }}</p>
                </div>
            </x-ui.panel>
        @else
            <nav class="tf-picker" aria-label="{{ __('tutorial_funnel.picker') }}">
                @foreach ($versions as $tutorial => $list)
                    @foreach ($list as $version)
                        @php($isCurrent = $tutorial === $selected['tutorial'] && $version === $selected['version'])
                        <a href="{{ route('admin.tutorials.funnel', ['tutorial' => $tutorial, 'version' => $version]) }}" data-tutorial="{{ $tutorial }}" data-version="{{ $version }}" @if ($isCurrent) aria-current="page" @endif>
                            <span>{{ $tutorial }}</span> <small>{{ __('tutorial_funnel.version', ['version' => $version]) }}</small>
                        </a>
                    @endforeach
                @endforeach
            </nav>

            <dl class="ps-kpis">
                <div class="ps-kpi">
                    <dt>{{ __('tutorial_funnel.started') }}</dt>
                    <dd class="ps-kpi__value" data-stat="started"><x-number :value="$funnel['started']" /></dd>
                    <dd class="ps-kpi__hint">{{ __('tutorial_funnel.started_hint') }}</dd>
                </div>
                <div class="ps-kpi">
                    <dt>{{ __('tutorial_funnel.completed') }}</dt>
                    <dd class="ps-kpi__value" data-stat="completed"><x-number :value="$funnel['completed']" /></dd>
                    <dd class="ps-kpi__hint">{{ __('tutorial_funnel.completed_hint', ['percent' => __('common.number.percent', ['value' => number_format($funnel['completion_rate'] * 100, 0, __('common.number.decimal'), __('common.number.thousands'))])]) }}</dd>
                </div>
                <div class="ps-kpi">
                    <dt>{{ __('tutorial_funnel.median_total') }}</dt>
                    <dd class="ps-kpi__value" data-stat="median-total"><x-duration :seconds="$funnel['median_total_seconds']" /></dd>
                    <dd class="ps-kpi__hint">{{ __('tutorial_funnel.median_total_hint') }}</dd>
                </div>
                <div class="ps-kpi">
                    <dt>{{ __('tutorial_funnel.skipped_tutorial') }}</dt>
                    <dd class="ps-kpi__value" data-stat="skipped-tutorial"><x-number :value="$funnel['skipped_tutorial']" /></dd>
                    <dd class="ps-kpi__hint">{{ __('tutorial_funnel.skipped_tutorial_hint') }}</dd>
                </div>
            </dl>

            <section class="ps-card ps-section" data-section="steps">
                <h2>{{ __('tutorial_funnel.steps_title') }}</h2>
                <p class="ps-meta">{{ __('tutorial_funnel.steps_hint') }}</p>
                <div class="ps-table-wrap">
                    <table class="ps-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('tutorial_funnel.step') }}</th>
                                <th scope="col" class="is-num">{{ __('tutorial_funnel.reached') }}</th>
                                <th scope="col" class="ps-table__bar-col">{{ __('tutorial_funnel.share') }}</th>
                                <th scope="col" class="is-num">{{ __('tutorial_funnel.median_time') }}</th>
                                <th scope="col" class="is-num">{{ __('tutorial_funnel.skip_rate') }}</th>
                                <th scope="col" class="is-num">{{ __('tutorial_funnel.quit') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($funnel['steps'] as $step)
                                <tr data-step="{{ $step['step'] }}" @class(['tf-worst' => $step['quit'] > 0 && $step['quit'] === max(array_column($funnel['steps'], 'quit'))])>
                                    <th scope="row">
                                        <span class="ps-stage__badge" aria-hidden="true">{{ $loop->iteration }}</span>
                                        <code class="ps-table__name" title="{{ $step['step'] }}">{{ $step['step'] }}</code>
                                    </th>
                                    <td class="is-num" data-col="reached"><x-number :value="$step['reached']" /></td>
                                    <td class="ps-table__bar-col">
                                        <div class="ps-table__bar">
                                            <span class="ps-bar" aria-hidden="true"><span style="--ps-value: {{ round($step['reached_rate'], 4) }}"></span></span>
                                            <small data-col="share"><x-percent :ratio="$step['reached_rate']" /></small>
                                        </div>
                                    </td>
                                    <td class="is-num" data-col="median"><x-duration :seconds="$step['median_seconds']" /></td>
                                    <td class="is-num" data-col="skip-rate"><x-percent :ratio="$step['skip_rate']" /></td>
                                    <td class="is-num" data-col="quit"><x-number :value="$step['quit']" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <p class="ps-meta tf-retention">{{ __('tutorial_funnel.retention', ['days' => $retentionDays]) }}</p>
        @endif
    </div>
@endsection
