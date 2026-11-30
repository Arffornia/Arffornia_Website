@extends('admin.layout')

@section('title', __('achievements_admin.events.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/badges.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('achievements_admin.events.title')" :lead="__('achievements_admin.events.lead')">
            <x-slot:actions>
                <x-ui.button :href="route('admin.achievements.index')" variant="ghost" size="sm">← {{ __('admin.content.back') }}</x-ui.button>
            </x-slot:actions>
        </x-admin.head>

        @include('admin.partials.flash')

        <x-ui.panel as="form" class="ui-admin-form" method="POST" action="{{ route('admin.achievements.events.store') }}">
            @csrf
            <div class="ui-admin-split">
                <div class="ui-field">
                    <label for="participation">{{ __('achievements_admin.events.participation') }}</label>
                    <select class="ui-input" id="participation" name="participation">
                        <option value="">{{ __('achievements_admin.events.none') }}</option>
                        @foreach ($options as $id => $name)<option value="{{ $id }}" @selected(old('participation') === $id)>{{ $name }} ({{ $id }})</option>@endforeach
                    </select>
                    @error('participation')<p class="ui-field__error">{{ $message }}</p>@enderror
                </div>
                <div class="ui-field">
                    <label for="winner">{{ __('achievements_admin.events.winner') }}</label>
                    <select class="ui-input" id="winner" name="winner">
                        <option value="">{{ __('achievements_admin.events.none') }}</option>
                        @foreach ($options as $id => $name)<option value="{{ $id }}" @selected(old('winner', 'arffornia:champion') === $id)>{{ $name }} ({{ $id }})</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="ui-admin-split">
                <div class="ui-field">
                    <label for="participants">{{ __('achievements_admin.events.participants') }}</label>
                    <textarea class="ui-input" id="participants" name="participants" rows="8">{{ old('participants') }}</textarea>
                </div>
                <div class="ui-field">
                    <label for="winners">{{ __('achievements_admin.events.winners') }}</label>
                    <textarea class="ui-input" id="winners" name="winners" rows="8">{{ old('winners') }}</textarea>
                </div>
            </div>
            <small class="badges__note">{{ __('achievements_admin.events.names_hint') }}</small>
            <div class="ui-field">
                <label for="reason">{{ __('achievements_admin.events.reason') }}</label>
                <input class="ui-input" type="text" id="reason" name="reason" required minlength="3" maxlength="255" value="{{ old('reason') }}">
                @error('reason')<p class="ui-field__error">{{ $message }}</p>@enderror
            </div>
            <div class="ui-admin-form__actions"><x-ui.button type="submit">{{ __('achievements_admin.events.submit') }}</x-ui.button></div>
        </x-ui.panel>
    </div>
@endsection
