@extends('admin.layout')

@section('title', $achievement ? __('achievements_admin.edit') : __('achievements_admin.new'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/badges.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="$achievement ? __('achievements_admin.edit') . ' · ' . $achievement->doc()->name() : __('achievements_admin.new')" :lead="__('achievements_admin.form_lead')">
            <x-slot:actions>
                @if ($achievement)
                    <x-ui.button :href="route('admin.achievements.show', $achievement)" variant="ghost" size="sm">{{ __('achievements_admin.manage') }}</x-ui.button>
                @endif
                <x-ui.button :href="route('admin.achievements.index')" variant="ghost" size="sm">← {{ __('admin.content.back') }}</x-ui.button>
            </x-slot:actions>
        </x-admin.head>

        @include('admin.partials.flash')

        <div class="ach-admin__editor" data-ach-editor data-preview-url="{{ route('admin.achievements.preview') }}" data-csrf="{{ csrf_token() }}">
            <x-ui.panel as="form" class="ui-admin-form" method="POST" action="{{ $achievement ? route('admin.achievements.update', $achievement) : route('admin.achievements.store') }}">
                @csrf
                @if ($achievement)
                    @method('PUT')
                @endif
                <div class="ui-field">
                    <label for="document">{{ __('achievements_admin.document') }}</label>
                    <textarea class="ui-input ach-admin__json" id="document" name="document" rows="28" spellcheck="false" data-ach-json @error('document') aria-invalid="true" aria-describedby="document-error" @enderror>{{ $json }}</textarea>
                    @error('document')
                        <p class="ui-field__error" id="document-error">{{ $message }}</p>
                    @enderror
                    <small class="badges__note">{{ __('achievements_admin.document_hint') }}</small>
                </div>
                <div class="ui-admin-form__actions">
                    <x-ui.button type="submit">{{ __('admin.content.save') }}</x-ui.button>
                    @if ($achievement && $achievement->status !== \App\Models\Achievement::PUBLISHED)
                        <x-ui.button type="submit" variant="ghost" formaction="{{ route('admin.achievements.publish', $achievement) }}" formmethod="POST" data-ach-publish>{{ __('achievements_admin.publish') }}</x-ui.button>
                    @endif
                </div>
            </x-ui.panel>

            <div class="ach-admin__side">
                <x-ui.panel class="ui-admin-form">
                    <h2 class="ui-h3">{{ __('achievements_admin.lint_title') }}</h2>
                    <ul class="ach-admin__findings" data-ach-findings aria-live="polite">
                        @forelse ($findings as $finding)
                            <li @class(['is-error' => $finding->isError()])>{{ \App\Http\Controllers\AdminAchievementController::findingText($finding) }}</li>
                        @empty
                            <li class="is-ok">{{ __('achievements_admin.lint_clean') }}</li>
                        @endforelse
                    </ul>
                    <template data-ach-clean><li class="is-ok">{{ __('achievements_admin.lint_clean') }}</li></template>
                </x-ui.panel>
                <x-ui.panel class="ui-admin-form">
                    <h2 class="ui-h3">{{ __('achievements_admin.preview') }}</h2>
                    <div class="ach-admin__preview" data-ach-preview></div>
                </x-ui.panel>
            </div>
        </div>
    </div>
@endsection

@section('script')
    @vite(['resources/js/admin-achievements.ts'])
@endsection
