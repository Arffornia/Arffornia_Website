@extends('admin.layout')

@section('title', __('admin.content.news_title'))

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('admin.content.news_title')" :lead="__('admin.content.news_lead')">
            <x-slot:actions>
                <x-ui.button :href="route('admin.news.create')">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>{{ __('admin.content.news_new') }}
                </x-ui.button>
            </x-slot:actions>
        </x-admin.head>


        <x-ui.panel>
            @if ($newsList->isEmpty())
                <div class="ui-empty">
                    <x-ui.hex as="span"><x-ui.px-icon name="scroll" /></x-ui.hex>
                    <p>{{ __('admin.content.news_empty') }}</p>
                </div>
            @else
                <div class="ui-table-wrap">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin.content.title') }} · {{ __('admin.content.locale_en') }}</th>
                                <th scope="col">{{ __('admin.content.title') }} · {{ __('admin.content.locale_fr') }}</th>
                                <th scope="col">{{ __('admin.content.published') }}</th>
                                <th scope="col" class="is-actions"><span class="ui-visually-hidden">{{ __('admin.content.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($newsList as $news)
                                <tr>
                                    <td>@include('admin.partials.text-cell', ['value' => $news->title])</td>
                                    <td>@include('admin.partials.text-cell', ['value' => $news->title_fr])</td>
                                    <td class="is-dim">{{ $news->created_at?->format('d/m/Y') }}</td>
                                    <td class="is-actions">
                                        @include('admin.partials.edit-link', ['href' => route('admin.news.edit', $news)])
                                        <x-ui.button :href="route('admin.news.delete', $news)" variant="ghost" size="sm">{{ __('admin.content.delete') }}</x-ui.button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panel>
    </div>
@endsection
