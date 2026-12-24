@extends('admin.layout')

@section('title', __('admin.crash.title'))

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('admin.crash.title')" :lead="__('admin.crash.lead')" />

        <x-ui.panel>
            @if ($reports->isEmpty())
                <div class="ui-empty">
                    <x-ui.hex as="span"><x-ui.px-icon name="flame" /></x-ui.hex>
                    <p>{{ __('admin.crash.empty') }}</p>
                </div>
            @else
                <div class="ui-table-wrap">
                    <table class="ui-table ui-crash-table">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">{{ __('admin.crash.date') }}</th>
                                <th scope="col">{{ __('admin.crash.player') }}</th>
                                <th scope="col">{{ __('admin.crash.environment') }}</th>
                                <th scope="col">{{ __('admin.crash.launcher') }}</th>
                                <th scope="col">{{ __('admin.crash.exception') }}</th>
                                <th scope="col">{{ __('admin.crash.discord') }}</th>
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
                                    <td>{{ $report->environment }}</td>
                                    <td class="is-dim">{{ $report->launcher_version ?? '?' }}</td>
                                    <td><code class="ui-crash-exception">{{ $report->first_exception ?? __('admin.crash.none') }}</code></td>
                                    <td class="is-dim">{{ $report->notified_at ? __('admin.crash.posted') : __('admin.crash.not_posted') }}</td>
                                    <td>{{ $report->status->label() }}</td>
                                    <td class="is-actions">
                                        <x-ui.button :href="route('admin.crash-reports.show', $report)" variant="ghost" size="sm">{{ __('admin.crash.open') }}</x-ui.button>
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
                    <x-ui.button :href="$reports->previousPageUrl()" variant="ghost" size="sm">← {{ __('admin.crash.newer') }}</x-ui.button>
                @endif
                @if ($reports->nextPageUrl())
                    <x-ui.button :href="$reports->nextPageUrl()" variant="ghost" size="sm">{{ __('admin.crash.older') }} →</x-ui.button>
                @endif
            </nav>
        @endif
    </div>
@endsection
