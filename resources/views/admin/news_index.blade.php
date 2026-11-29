@extends('admin.layout')

@section('extraHead')
    @include('admin.partials.content-head')
@endsection

@section('content')
    <main class="standart-page ac-page">
        <div class="ac-header">
            <h1>{{ __('admin.content.news_title') }}</h1>
            <a class="ac-button" href="{{ route('admin.news.create') }}">{{ __('admin.content.news_new') }}</a>
        </div>
        <table class="ac-table">
            <thead>
                <tr>
                    <th scope="col">{{ __('admin.content.locale_en') }}</th>
                    <th scope="col">{{ __('admin.content.locale_fr') }}</th>
                    <th scope="col">{{ __('admin.content.published') }}</th>
                    <th scope="col"><span class="visually-hidden">{{ __('admin.content.edit') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($newsList as $news)
                    <tr>
                        <td>{{ $news->title ?: '—' }}</td>
                        <td>{{ $news->title_fr ?: '—' }}</td>
                        <td>{{ $news->created_at?->format('d/m/Y') }}</td>
                        <td><a href="{{ route('admin.news.edit', $news) }}">{{ __('admin.content.edit') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="4">{{ __('admin.content.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </main>
@endsection
