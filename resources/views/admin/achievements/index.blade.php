@extends('admin.layout')

@section('title', __('achievements_admin.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/badges.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('achievements_admin.title')" :lead="__('achievements_admin.lead', ['version' => $version])">
            <x-slot:actions>
                <x-ui.button :href="route('admin.achievements.events')" variant="ghost">{{ __('achievements_admin.events.title') }}</x-ui.button>
                <x-ui.button :href="route('admin.achievements.create')">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>{{ __('achievements_admin.new') }}
                </x-ui.button>
            </x-slot:actions>
        </x-admin.head>

        @include('admin.partials.flash')

        @if ($paused->isNotEmpty())
            <x-ui.panel class="ui-admin-form">
                <h2 class="ui-h3">{{ __('achievements_admin.paused_title') }}</h2>
                <p class="badges__note">{{ __('achievements_admin.paused_hint', ['count' => config('achievements.burst_per_minute')]) }}</p>
                @foreach ($paused as $player)
                    <form method="POST" action="{{ route('admin.achievements.unpause', $player) }}" class="ach-admin__inline">
                        @csrf
                        <b>{{ $player->name }}</b> <small>{{ $player->achievements_paused_at->diffForHumans() }}</small>
                        <x-ui.button type="submit" size="sm" variant="ghost">{{ __('achievements_admin.unpause') }}</x-ui.button>
                    </form>
                @endforeach
            </x-ui.panel>
        @endif

        <x-ui.panel>
            @if ($achievements->isEmpty())
                <div class="ui-empty">
                    <x-ui.hex as="span"><x-ui.px-icon name="trophy" /></x-ui.hex>
                    <p>{{ __('achievements_admin.empty') }}</p>
                </div>
            @else
                <div class="ui-table-wrap">
                    <table class="ui-table ach-admin__table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('achievements_admin.col.badge') }}</th>
                                <th scope="col">{{ __('achievements_admin.col.category') }}</th>
                                <th scope="col">{{ __('achievements_admin.col.tiers') }}</th>
                                <th scope="col">{{ __('achievements_admin.col.source') }}</th>
                                <th scope="col">{{ __('achievements_admin.col.status') }}</th>
                                <th scope="col">{{ __('achievements_admin.col.holders') }}</th>
                                <th scope="col" class="is-actions"><span class="ui-visually-hidden">{{ __('admin.content.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($achievements as $achievement)
                                @php($doc = $achievement->doc())
                                <tr data-achievement="{{ $achievement->id }}">
                                    <td>
                                        <a class="ach-admin__name" href="{{ route('admin.achievements.show', $achievement) }}">
                                            <img src="{{ $doc->iconUrl(36) }}" alt="" width="24" height="24" loading="lazy">
                                            <span><b>{{ $doc->name() }}</b><small>{{ __('achievements_admin.id_version', ['id' => $achievement->id, 'version' => $achievement->version]) }}</small></span>
                                        </a>
                                    </td>
                                    <td>{{ __('badges.categories.' . $doc->category()) }} @if ($doc->visibility() !== 'visible')<span class="ui-tag">{{ __('achievements_admin.visibility.' . $doc->visibility()) }}</span>@endif</td>
                                    <td>
                                        @foreach ($doc->levels() as $level)
                                            <span class="badge-tier badge-tier--{{ $level['tier'] }}">{{ __('badges.tiers.' . $level['tier']) }}</span>@if (! $loop->last) · @endif
                                        @endforeach
                                    </td>
                                    <td class="is-dim">{{ __('achievements_admin.sources.' . $doc->source()) }}</td>
                                    <td><span @class(['ui-tag', 'ach-admin__status', 'is-' . $achievement->status])>{{ __('achievements_admin.status.' . $achievement->status) }}</span></td>
                                    <td class="is-dim">{{ $holders[$achievement->id] ?? 0 }}</td>
                                    <td class="is-actions">@include('admin.partials.edit-link', ['href' => route('admin.achievements.edit', $achievement)])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panel>

        @include('admin.achievements.audit', ['audit' => $audit])
    </div>
@endsection
