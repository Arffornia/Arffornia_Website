@extends('admin.layout')

@section('title', __('admin.problem.title'))

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('admin.problem.title')" :lead="__('admin.problem.lead', ['days' => config('problem_reports.retention_days')])">
            <x-slot:actions>
                <x-ui.button :href="route('admin.problem-reports.index')" :variant="$fixed ? 'ghost' : 'primary'" size="sm" :aria-current="$fixed ? null : 'page'">{{ __('admin.problem.open_tab') }}</x-ui.button>
                <x-ui.button :href="route('admin.problem-reports.index', ['status' => 'fixed'])" :variant="$fixed ? 'primary' : 'ghost'" size="sm" :aria-current="$fixed ? 'page' : null">{{ __('admin.problem.fixed_tab') }}</x-ui.button>
            </x-slot:actions>
        </x-admin.head>

        <x-ui.panel>
            @if ($reports->isEmpty())
                <div class="ui-empty">
                    <x-ui.hex as="span"><x-ui.px-icon name="warn" /></x-ui.hex>
                    <p>{{ __($fixed ? 'admin.problem.empty_fixed' : 'admin.problem.empty') }}</p>
                </div>
            @else
                <div class="ui-table-wrap">
                    <table class="ui-table ui-problem-table">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">{{ __('admin.problem.date') }}</th>
                                <th scope="col">{{ __('admin.problem.player') }}</th>
                                <th scope="col">{{ __('admin.problem.message') }}</th>
                                <th scope="col">{{ __('admin.problem.target') }}</th>
                                <th scope="col">{{ __('admin.problem.screenshot') }}</th>
                                <th scope="col">{{ __('admin.answer.status') }}</th>
                                <th scope="col" class="is-actions"><span class="ui-visually-hidden">{{ __('admin.content.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($reports as $report)
                                <tr>
                                    <td class="is-num">{{ $report->id }}</td>
                                    <td class="is-dim">{{ $report->created_at?->format('d/m/Y H:i') }}</td>
                                    <td>{{ $report->user?->name ?? '?' }}</td>
                                    <td>{{ $report->message }}</td>
                                    <td class="is-dim">{{ $report->context['target_block'] ?? __('admin.problem.none') }}</td>
                                    <td class="is-dim">{{ __($report->has_screenshot ? 'admin.problem.yes' : 'admin.problem.no') }}</td>
                                    <td>{{ $report->status->label() }}</td>
                                    <td class="is-actions">
                                        <x-ui.button :href="route('admin.problem-reports.show', $report)" variant="ghost" size="sm">{{ __('admin.problem.open') }}</x-ui.button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panel>

        @if ($reports->hasPages())
            <nav class="ui-crash-pager">
                @if ($reports->previousPageUrl())
                    <x-ui.button :href="$reports->previousPageUrl()" variant="ghost" size="sm">← {{ __('admin.problem.newer') }}</x-ui.button>
                @endif
                @if ($reports->nextPageUrl())
                    <x-ui.button :href="$reports->nextPageUrl()" variant="ghost" size="sm">{{ __('admin.problem.older') }} →</x-ui.button>
                @endif
            </nav>
        @endif
    </div>
@endsection
