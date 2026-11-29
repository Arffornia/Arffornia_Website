@extends('admin.layout')

@section('title', $news->exists ? __('admin.content.news_edit') : __('admin.content.news_new'))

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="$news->exists ? __('admin.content.news_edit') : __('admin.content.news_new')" :lead="__('admin.content.fallback_hint')">
            <x-slot:actions>
                <x-ui.button :href="route('admin.news.index')" variant="ghost" size="sm">← {{ __('admin.content.back') }}</x-ui.button>
            </x-slot:actions>
        </x-admin.head>

        @include('admin.partials.flash')

        <x-ui.panel as="form" class="ui-admin-form" method="POST" action="{{ $news->exists ? route('admin.news.update', $news) : route('admin.news.store') }}">
            @csrf
            @if ($news->exists)
                @method('PUT')
            @endif
            @include('admin.partials.bilingual-field', ['name' => 'title', 'label' => __('admin.content.field_title'), 'model' => $news])
            @include('admin.partials.bilingual-field', ['name' => 'content', 'label' => __('admin.content.field_content'), 'model' => $news, 'multiline' => true])
            <div class="ui-field">
                <label for="imgUrl">{{ __('admin.content.field_image') }}</label>
                <input class="ui-input" type="text" id="imgUrl" name="imgUrl" value="{{ old('imgUrl', $news->imgUrl) }}" @error('imgUrl') aria-invalid="true" aria-describedby="imgUrl-error" @enderror>
                @error('imgUrl')
                    <p class="ui-field__error" id="imgUrl-error">{{ $message }}</p>
                @enderror
            </div>
            <div class="ui-admin-form__actions">
                <x-ui.button type="submit">{{ __('admin.content.save') }}</x-ui.button>
            </div>
        </x-ui.panel>
    </div>
@endsection
