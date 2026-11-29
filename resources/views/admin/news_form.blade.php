@extends('admin.layout')

@section('extraHead')
    @include('admin.partials.content-head')
@endsection

@section('content')
    <main class="standart-page ac-page">
        <div class="ac-header">
            <h1>{{ $news->exists ? __('admin.content.news_edit') : __('admin.content.news_new') }}</h1>
            <a href="{{ route('admin.news.index') }}">{{ __('admin.content.back') }}</a>
        </div>
        @if (session('status'))
            <p class="ac-status" role="status">{{ session('status') }}</p>
        @endif
        <p class="ac-hint">{{ __('admin.content.fallback_hint') }}</p>
        <form class="ac-form" method="POST" action="{{ $news->exists ? route('admin.news.update', $news) : route('admin.news.store') }}">
            @csrf
            @if ($news->exists)
                @method('PUT')
            @endif
            @include('admin.partials.bilingual-field', ['name' => 'title', 'label' => __('admin.content.field_title'), 'model' => $news])
            @include('admin.partials.bilingual-field', ['name' => 'content', 'label' => __('admin.content.field_content'), 'model' => $news, 'multiline' => true])
            <div class="ac-single">
                <label for="imgUrl">{{ __('admin.content.field_image') }}</label>
                <input type="text" id="imgUrl" name="imgUrl" value="{{ old('imgUrl', $news->imgUrl) }}">
                @error('imgUrl')
                    <p class="ac-error">{{ $message }}</p>
                @enderror
            </div>
            <button class="ac-button" type="submit">{{ __('admin.content.save') }}</button>
        </form>
    </main>
@endsection
