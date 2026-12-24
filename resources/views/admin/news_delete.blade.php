@extends('admin.layout')

@section('title', __('admin.content.news_delete'))

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('admin.content.news_delete')" :lead="__('admin.content.news_delete_lead')" />

        <x-ui.panel as="form" class="ui-admin-form" method="POST" :action="route('admin.news.destroy', $news)">
            @csrf
            @method('DELETE')
            <h2 class="ui-h3">{{ $news->localized('title') }}</h2>
            <p class="ui-field__hint">{{ __('admin.content.published') }} · {{ $news->created_at?->format('d/m/Y') }}</p>
            <div class="ui-admin-form__actions">
                <x-ui.button :href="route('admin.news.index')" variant="ghost">{{ __('admin.content.keep') }}</x-ui.button>
                <x-ui.button type="submit">{{ __('admin.content.news_delete_confirm') }}</x-ui.button>
            </div>
        </x-ui.panel>
    </div>
@endsection
