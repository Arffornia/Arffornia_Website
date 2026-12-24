@extends('layout')

@section('title', __('reports.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/reports.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page reports">
        <x-ui.page-head :eyebrow="__('reports.eyebrow')" :title="__('reports.title')" :lead="__('reports.lead', ['days' => config('problem_reports.retention_days')])" />

        @if ($reports->isEmpty())
            <x-ui.panel class="ui-empty">
                <x-ui.hex as="span"><x-ui.px-icon name="check" /></x-ui.hex>
                <p>{{ __('reports.empty') }}</p>
            </x-ui.panel>
        @else
            <ul class="reports__list">
                @foreach ($reports as $report)
                    <x-ui.panel as="li" class="reports__item" data-report="{{ $report['kind'] }}-{{ $report['number'] }}">
                        <header>
                            <h2 class="ui-h3">{{ __('reports.kind.' . $report['kind'], ['number' => $report['number']]) }}</h2>
                            <span class="ui-tag reports__status reports__status--{{ $report['status']->value }}">{{ $report['status']->label() }}</span>
                        </header>
                        @if ($report['sent_at'])
                            <time datetime="{{ $report['sent_at']->toIso8601String() }}">{{ __('reports.sent', ['date' => $report['sent_at']->locale(app()->getLocale())->isoFormat('LL')]) }}</time>
                        @endif
                        <p class="reports__text">{{ $report['text'] ?? __('reports.no_text') }}</p>
                        @if (filled($report['reply']))
                            <div class="reports__reply">
                                <b>{{ __('reports.reply') }}</b>
                                <p>{{ $report['reply'] }}</p>
                            </div>
                        @endif
                    </x-ui.panel>
                @endforeach
            </ul>
        @endif

        <x-ui.button :href="url('/profile')" variant="ghost" size="sm">← {{ __('reports.back') }}</x-ui.button>
    </div>
@endsection
