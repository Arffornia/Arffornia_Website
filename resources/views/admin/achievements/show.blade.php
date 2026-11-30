@extends('admin.layout')

@section('title', $doc->name())

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/badges.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="$doc->name()" :lead="__('achievements_admin.id_version', ['id' => $achievement->id, 'version' => $achievement->version]) . ' · ' . __('achievements_admin.status.' . $achievement->status)">
            <x-slot:actions>
                @if ($achievement->status !== \App\Models\Achievement::PUBLISHED)
                    <form method="POST" action="{{ route('admin.achievements.publish', $achievement) }}">@csrf<x-ui.button type="submit" size="sm">{{ __('achievements_admin.publish') }}</x-ui.button></form>
                @else
                    <form method="POST" action="{{ route('admin.achievements.retire', $achievement) }}" data-confirm="{{ __('achievements_admin.retire_confirm') }}">@csrf<x-ui.button type="submit" size="sm" variant="ghost">{{ __('achievements_admin.retire') }}</x-ui.button></form>
                @endif
                <x-ui.button :href="route('admin.achievements.edit', $achievement)" variant="ghost" size="sm">{{ __('achievements_admin.edit') }}</x-ui.button>
                <x-ui.button :href="route('admin.achievements.index')" variant="ghost" size="sm">← {{ __('admin.content.back') }}</x-ui.button>
            </x-slot:actions>
        </x-admin.head>

        @include('admin.partials.flash')

        <div class="ui-admin-split">
            <div class="ach-admin__side">
                <x-ui.panel class="ui-admin-form">
                    <x-badge-card :badge="[...$card, 'earned' => true]" :href="false" />
                </x-ui.panel>
                <x-ui.panel class="ui-admin-form">
                    <h2 class="ui-h3">{{ __('achievements_admin.backfill.title') }}</h2>
                    @if ($backfillable)
                        <p class="badges__note">{{ __('achievements_admin.backfill.hint') }}</p>
                        @if ($dryRun)
                            <p data-dry-run>{{ __('achievements_admin.backfill.result', ['players' => $dryRun['players'], 'levels' => $dryRun['levels']]) }}@if ($dryRun['names'] !== []) <small>({{ implode(', ', $dryRun['names']) }})</small>@endif</p>
                        @endif
                        <div class="ui-admin-form__actions">
                            <form method="POST" action="{{ route('admin.achievements.backfill', $achievement) }}">@csrf<input type="hidden" name="dry_run" value="1"><x-ui.button type="submit" size="sm" variant="ghost">{{ __('achievements_admin.backfill.dry_run') }}</x-ui.button></form>
                            @if ($achievement->status === \App\Models\Achievement::PUBLISHED)
                                <form method="POST" action="{{ route('admin.achievements.backfill', $achievement) }}">@csrf<x-ui.button type="submit" size="sm">{{ __('achievements_admin.backfill.run') }}</x-ui.button></form>
                            @endif
                        </div>
                    @else
                        <p class="badges__note">{{ __('achievements_admin.backfill.unsupported') }}</p>
                    @endif
                </x-ui.panel>
            </div>
            <div class="ach-admin__side">
                <x-ui.panel as="form" class="ui-admin-form" method="POST" action="{{ route('admin.achievements.grant', $achievement) }}">
                    @csrf
                    <h2 class="ui-h3">{{ __('achievements_admin.grant.title') }}</h2>
                    @include('admin.achievements.player-fields', ['prefix' => 'grant', 'levels' => $levels, 'all' => false])
                    <div class="ui-admin-form__actions"><x-ui.button type="submit" size="sm">{{ __('achievements_admin.grant.submit') }}</x-ui.button></div>
                </x-ui.panel>
                <x-ui.panel as="form" class="ui-admin-form" method="POST" action="{{ route('admin.achievements.revoke', $achievement) }}">
                    @csrf
                    <h2 class="ui-h3">{{ __('achievements_admin.revoke.title') }}</h2>
                    <p class="badges__note">{{ __('achievements_admin.revoke.hint') }}</p>
                    @include('admin.achievements.player-fields', ['prefix' => 'revoke', 'levels' => $levels, 'all' => true])
                    <div class="ui-admin-form__actions"><x-ui.button type="submit" size="sm" variant="ghost">{{ __('achievements_admin.revoke.submit') }}</x-ui.button></div>
                </x-ui.panel>
            </div>
        </div>

        <x-ui.panel class="ui-admin-form">
            <h2 class="ui-h3">{{ __('achievements_admin.stats.title') }}</h2>
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead><tr>
                        <th scope="col">{{ __('achievements_admin.stats.level') }}</th>
                        <th scope="col">{{ __('achievements_admin.stats.target') }}</th>
                        <th scope="col">{{ __('achievements_admin.col.holders') }}</th>
                        <th scope="col">{{ __('achievements_admin.stats.share') }}</th>
                        <th scope="col">{{ __('achievements_admin.stats.median') }}</th>
                        <th scope="col">{{ __('achievements_admin.stats.recent') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($levels as $level)
                            <tr>
                                <td><span class="badge-tier badge-tier--{{ $level['tier'] }}">{{ \App\Achievements\AchievementDocument::roman($level['level']) }} · {{ __('badges.tiers.' . $level['tier']) }}</span></td>
                                <td>{{ number_format($level['target'], 0, __('common.number.decimal'), __('common.number.thousands')) }}</td>
                                <td>{{ $level['holders'] }}</td>
                                <td class="is-dim">{{ $level['share'] === null ? __('achievements_admin.stats.too_few') : \App\Achievements\BadgeService::percent($level['share']) }}</td>
                                <td class="is-dim">{{ $level['median_days'] === null ? '-' : trans_choice('achievements_admin.stats.days', $level['median_days'], ['count' => $level['median_days']]) }}</td>
                                <td class="is-dim">{{ $level['last_30_days'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panel>

        <x-ui.panel class="ui-admin-form">
            <h2 class="ui-h3">{{ __('achievements_admin.holders_title') }}</h2>
            @if ($holders->isEmpty())
                <p class="badges__note">{{ __('achievements_admin.no_holders') }}</p>
            @else
                <div class="ui-table-wrap">
                    <table class="ui-table">
                        <thead><tr>
                            <th scope="col">{{ __('achievements_admin.player_col') }}</th>
                            <th scope="col">{{ __('achievements_admin.stats.level') }}</th>
                            <th scope="col">{{ __('achievements_admin.col.source') }}</th>
                            <th scope="col">{{ __('achievements_admin.date') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($holders as $unlock)
                                <tr @class(['is-dim' => $unlock->revoked_at !== null])>
                                    <td><a href="{{ url('/profile/' . rawurlencode($unlock->user->name)) }}">{{ $unlock->user->name }}</a></td>
                                    <td>{{ \App\Achievements\AchievementDocument::roman($unlock->level) }}</td>
                                    <td>{{ __('achievements_admin.unlock_sources.' . $unlock->source) }}@if ($unlock->revoked_at) · {{ __('achievements_admin.revoked', ['reason' => $unlock->revoke_reason]) }}@endif</td>
                                    <td>{{ $unlock->unlocked_at->locale(app()->getLocale())->isoFormat('lll') }}</td>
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

@section('script')
    @vite(['resources/js/admin-achievements.ts'])
@endsection
