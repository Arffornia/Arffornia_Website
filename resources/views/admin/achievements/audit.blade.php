<x-ui.panel class="ui-admin-form ach-admin__audit">
    <h2 class="ui-h3">{{ __('achievements_admin.audit.title') }}</h2>
    @if ($audit->isEmpty())
        <p class="badges__note">{{ __('achievements_admin.audit.empty') }}</p>
    @else
        <ul>
            @foreach ($audit as $entry)
                <li>
                    <time datetime="{{ \Illuminate\Support\Carbon::parse($entry->created_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($entry->created_at)->locale(app()->getLocale())->isoFormat('lll') }}</time>
                    <span>{{ __('achievements_admin.audit.actions.' . $entry->action, ['id' => $entry->achievement_id ?? '-', 'level' => $entry->level ?? '-', 'player' => $entry->player ?? '-']) }}</span>
                    <small>{{ $entry->actor }}@if ($entry->reason) · {{ $entry->reason }}@endif</small>
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.panel>
