@extends('admin.layout')

@section('title', __('journal.page.title'))

@section('content')
    <div class="ui-wrap ui-page ui-admin-page ui-admin-journal">
        <x-admin.head :title="__('journal.page.title')" :lead="__('journal.page.lead')" />

        <x-ui.panel as="form" class="ui-admin-form" method="GET" action="{{ route('admin.journal') }}">
            <div class="ui-admin-journal__hours">
                @foreach (['from' => $from, 'to' => $to] as $name => $value)
                    <div class="ui-field">
                        <label for="journal-{{ $name }}">{{ __('journal.page.' . $name) }}</label>
                        <input class="ui-input" id="journal-{{ $name }}" type="datetime-local" name="{{ $name }}" value="{{ $value }}" aria-describedby="journal-hint">
                    </div>
                @endforeach
            </div>
            <p class="ui-field__hint" id="journal-hint">{{ __('journal.page.zone') }}</p>
            @if ($error)<p class="ui-field__error" role="alert">{{ $error }}</p>@endif
            <div class="ui-admin-form__actions"><x-ui.button type="submit">{{ __('journal.page.show') }}</x-ui.button></div>
        </x-ui.panel>

        <div class="ui-admin-journal__texts">
            @foreach ($texts as $locale => $text)
                <x-ui.panel as="section" class="ui-admin-form" aria-labelledby="journal-{{ $locale }}">
                    <h2 class="ui-h3" id="journal-{{ $locale }}">{{ __('journal.page.text_in.' . $locale) }}</h2>
                    <p class="ui-admin-journal__text" lang="{{ $locale }}" data-journal="{{ $locale }}">{{ $text }}</p>
                    <div class="ui-admin-form__actions"><x-ui.button variant="ghost" data-journal-copy="{{ $locale }}" data-copied="{{ __('journal.page.copied') }}">{{ __('journal.page.copy') }}</x-ui.button></div>
                </x-ui.panel>
            @endforeach
        </div>
    </div>
@endsection

@section('script')
    @vite(['resources/js/admin-journal.ts'])
@endsection
