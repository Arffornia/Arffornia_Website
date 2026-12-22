@extends('admin.layout')

@section('title', __('contract_admin.title'))

@php($fields = [
    ['name_en', 'text', null], ['name_fr', 'text', null], ['brief_en', 'text', null], ['brief_fr', 'text', null],
    ['item', 'text', 'item_hint'], ['crate_size', 'number', 'crate_hint'], ['decor', 'text', 'item_hint'],
])

@section('content')
    <div class="ui-wrap ui-page ui-admin-page ui-admin-contracts">
        <x-admin.head :title="__('contract_admin.title')" :lead="__('contract_admin.lead')">
            <x-slot:actions><x-ui.button :href="route('contract')" variant="ghost" size="sm">{{ __('contract_admin.open_page') }} →</x-ui.button></x-slot:actions>
        </x-admin.head>

        <div class="ui-admin-split">
            <x-ui.panel as="section" class="ui-admin-form">
                <h2 class="ui-h3">{{ __('contract_admin.live') }}</h2>
                @if ($live === null)
                    <p>{{ __('contract_admin.live_none') }}</p>
                @else
                    <p><b>{{ $live->text('name') }}</b><br>{{ __('contract_admin.live_state', ['lifted' => $live->lifted, 'hold' => $live->hold(), 'goal' => $live->goal]) }}</p>
                    <form method="POST" action="{{ route('admin.contracts.close') }}" data-confirm="{{ __('contract_admin.close_confirm') }}">@csrf<x-ui.button type="submit" variant="ghost" size="sm">{{ __('contract_admin.close') }}</x-ui.button></form>
                @endif
            </x-ui.panel>

            <x-ui.panel as="section" class="ui-admin-form">
                <h2 class="ui-h3">{{ __('contract_admin.next') }}</h2>
                <p><b>{{ $next->text('name') }}</b>, {{ __('contract_admin.' . ($next->exists ? 'next_chosen' : 'next_auto')) }}<br>
                    {{ __('contract_admin.next_when', ['date' => $nextOpening->locale(app()->getLocale())->isoFormat('dddd D MMMM'), 'goal' => $nextGoal, 'active' => $active]) }}</p>
                <form method="POST" action="{{ route('admin.contracts.plan') }}" class="ui-field">
                    @csrf
                    @method('PUT')
                    <label for="contract-key">{{ __('contract_admin.pick') }}</label>
                    <select class="ui-input" id="contract-key" name="key">
                        <option value="">{{ __('contract_admin.pick_auto') }}</option>
                        @foreach ($catalogue as $key => $entry)
                            <option value="{{ $key }}" @selected($next->exists && $next->key === $key)>{{ $entry['name'][app()->getLocale()] ?? $entry['name']['en'] }}</option>
                        @endforeach
                    </select>
                    <div class="ui-admin-form__actions"><x-ui.button type="submit" size="sm">{{ __('contract_admin.save') }}</x-ui.button></div>
                </form>
            </x-ui.panel>
        </div>

        <x-ui.panel as="form" class="ui-admin-form" method="POST" action="{{ route('admin.contracts.open') }}" data-confirm="{{ __('contract_admin.open_confirm') }}">
            @csrf
            <h2 class="ui-h3">{{ __('contract_admin.open_title') }}</h2>
            <p>{{ __('contract_admin.open_hint') }}</p>
            <div class="ui-field">
                <label for="contract-players">{{ __('contract_admin.players') }}</label>
                <input class="ui-input" id="contract-players" type="number" name="players" min="1" max="{{ config('contracts.max_players') }}" value="{{ old('players') }}" aria-describedby="contract-players-hint">
                <small id="contract-players-hint">{{ __('contract_admin.players_hint') }}</small>
                @error('players')<p class="ui-field__error">{{ $message }}</p>@enderror
            </div>
            <div class="ui-admin-form__actions"><x-ui.button type="submit" variant="ghost">{{ __('contract_admin.open') }}</x-ui.button></div>
        </x-ui.panel>

        <x-ui.panel as="form" class="ui-admin-form" method="POST" action="{{ route('admin.contracts.create') }}">
            @csrf
            <h2 class="ui-h3">{{ __('contract_admin.custom_title') }}</h2>
            <p>{{ __('contract_admin.custom_hint') }}</p>
            <div class="ui-admin-pairs">
            @foreach ($fields as [$name, $type, $hint])
                <div class="ui-field">
                    <label for="contract-{{ $name }}">{{ __('contract_admin.' . $name) }}</label>
                    <input class="ui-input" id="contract-{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ old($name) }}" required @if ($hint) aria-describedby="contract-{{ $name }}-hint" @endif>
                    @if ($hint)<small id="contract-{{ $name }}-hint">{{ __('contract_admin.' . $hint) }}</small>@endif
                    @error($name)<p class="ui-field__error">{{ $message }}</p>@enderror
                </div>
            @endforeach
            </div>
            <div class="ui-admin-form__actions"><x-ui.button type="submit">{{ __('contract_admin.custom_save') }}</x-ui.button></div>
        </x-ui.panel>
    </div>
@endsection

@section('script')
    @vite(['resources/js/admin-achievements.ts'])
@endsection
