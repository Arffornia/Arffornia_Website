@extends('admin.layout')

@section('title', __('admin.problem.report_title', ['id' => $report->id]))

@php
    $context = $report->context;
    $facts = [
        'dimension' => $context['dimension'] ?? null,
        'position' => isset($context['x'], $context['y'], $context['z']) ? "{$context['x']} {$context['y']} {$context['z']}" : null,
        'held_item' => $context['held_item'] ?? null,
        'target_block' => $context['target_block'] ?? null,
        'target_position' => $context['target_position'] ?? null,
        'goal' => $context['goal'] ?? null,
        'server_mod_version' => $context['server_mod_version'] ?? null,
        'client_mod_version' => $context['client_mod_version'] ?? null,
        'launcher_version' => $context['launcher_version'] ?? null,
        'language' => $context['language'] ?? null,
        'fps' => $context['fps'] ?? null,
        'memory' => isset($context['memory_used_mb'], $context['memory_max_mb']) ? "{$context['memory_used_mb']} / {$context['memory_max_mb']} MB" : null,
    ];
@endphp

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('admin.problem.report_title', ['id' => $report->id])" :lead="$report->created_at?->format('d/m/Y H:i:s')">
            <x-slot:actions>
                <x-ui.button :href="route('admin.problem-reports.index')" variant="ghost">← {{ __('admin.problem.back') }}</x-ui.button>
                <form method="POST" action="{{ route('admin.problem-reports.handled', $report) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="handled" value="{{ $report->handled_at ? 0 : 1 }}">
                    <x-ui.button type="submit">{{ __($report->handled_at ? 'admin.problem.mark_open' : 'admin.problem.mark_handled') }}</x-ui.button>
                </form>
            </x-slot:actions>
        </x-admin.head>

        <x-ui.panel class="ui-crash-meta">
            <dl>
                <div class="is-wide"><dt>{{ __('admin.problem.message') }}</dt><dd class="ui-crash-comment" data-problem-message>{{ $report->message }}</dd></div>
                <div><dt>{{ __('admin.problem.player') }}</dt><dd>{{ $report->user?->name ?? $report->player_uuid }}</dd></div>
                @foreach ($facts as $key => $value)
                    <div><dt>{{ __('admin.problem.fields.' . $key) }}</dt><dd class="ui-problem-fact">{{ $value ?? '?' }}</dd></div>
                @endforeach
                <div class="is-wide"><dt>{{ __('admin.problem.fields.machine_state') }}</dt><dd class="ui-crash-comment">{{ $context['machine_state'] ?? __('admin.problem.none') }}</dd></div>
            </dl>
        </x-ui.panel>

        <section class="ui-crash-text">
            <h2 class="ui-h3">{{ __('admin.problem.screenshot') }}</h2>
            @if ($report->screenshot !== null)
                <img class="ui-problem-shot" src="{{ route('admin.problem-reports.screenshot', $report) }}" alt="{{ __('admin.problem.screenshot_alt', ['id' => $report->id]) }}">
            @else
                <p class="ui-crash-missing">{{ __('admin.problem.no_screenshot') }}</p>
            @endif
        </section>

        <section class="ui-crash-text">
            <h2 class="ui-h3">{{ __('admin.problem.error_lines') }}</h2>
            @if (filled($report->error_lines))
                <div class="ui-crash-scroll" tabindex="0"><pre>{{ $report->error_lines }}</pre></div>
            @else
                <p class="ui-crash-missing">{{ __('admin.problem.no_errors') }}</p>
            @endif
        </section>

        <details class="ui-problem-delete">
            <summary>{{ __('admin.problem.delete') }}</summary>
            <form method="POST" action="{{ route('admin.problem-reports.destroy', $report) }}">
                @csrf
                @method('DELETE')
                <p>{{ __('admin.problem.delete_confirm') }}</p>
                <x-ui.button type="submit" variant="ghost" size="sm">{{ __('admin.problem.delete') }}</x-ui.button>
            </form>
        </details>
    </div>
@endsection
