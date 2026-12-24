@extends('admin.layout')

@section('title', __('admin.crash.report_title', ['id' => $report->id]))

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('admin.crash.report_title', ['id' => $report->id])" :lead="$report->created_at?->format('d/m/Y H:i:s')">
            <x-slot:actions>
                <x-ui.button :href="route('admin.crash-reports.index')" variant="ghost">← {{ __('admin.crash.back') }}</x-ui.button>
            </x-slot:actions>
        </x-admin.head>

        <x-ui.panel class="ui-crash-meta">
            <dl>
                <div><dt>{{ __('admin.crash.player') }}</dt><dd>{{ $report->user?->name ?? '?' }}</dd></div>
                <div><dt>{{ __('admin.crash.environment') }}</dt><dd>{{ $report->environment }}</dd></div>
                <div><dt>{{ __('admin.crash.launcher') }}</dt><dd>{{ $report->launcher_version ?? '?' }}</dd></div>
                <div><dt>{{ __('admin.crash.exit_code') }}</dt><dd>{{ $report->exit_code ?? '?' }}</dd></div>
                <div><dt>{{ __('admin.crash.discord') }}</dt><dd>{{ $report->notified_at ? __('admin.crash.posted') : __('admin.crash.not_posted') }}</dd></div>
                <div class="is-wide"><dt>{{ __('admin.crash.exception') }}</dt><dd><code class="ui-crash-exception">{{ $report->first_exception ?? __('admin.crash.none') }}</code></dd></div>
                <div class="is-wide"><dt>{{ __('admin.crash.comment') }}</dt><dd class="ui-crash-comment">{{ $report->comment ?? __('admin.crash.none') }}</dd></div>
            </dl>
        </x-ui.panel>

        <x-admin.report-answer :report="$report" :action="route('admin.crash-reports.answer', $report)" />

        @foreach (['crash_report' => 'crash_file', 'latest_log' => 'latest_log'] as $field => $label)
            <section class="ui-crash-text">
                <h2 class="ui-h3">{{ __('admin.crash.' . $label) }}</h2>
                @if (filled($report->{$field}))
                    {{-- The crash file starts with the exception; the log ends with it. The log box is column-reverse so it opens at the bottom, without script. --}}
                    <div class="ui-crash-scroll{{ $field === 'latest_log' ? ' ui-crash-scroll--end' : '' }}" tabindex="0" data-crash-text="{{ $field }}"><pre>{{ $report->{$field} }}</pre></div>
                @else
                    <p class="ui-crash-missing">{{ __('admin.crash.missing_text') }}</p>
                @endif
            </section>
        @endforeach
    </div>
@endsection
