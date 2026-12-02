@extends('layout')

@section('title', __('news.all'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/news/news.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page">
        <x-ui.page-head :eyebrow="__('news.eyebrow')" :title="__('news.all')" :lead="__('news.lead')" />

        @if ($newsList->isEmpty())
            <x-ui.panel class="news-empty">{{ __('news.empty') }}</x-ui.panel>
        @else
            <div class="news-grid">
                @foreach ($newsList as $news)
                    <a @class(['ui-panel', 'news-card', 'news-card--lead' => $loop->first]) href="{{ url('news/' . $news->id) }}">
                        <img class="news-card__img" src="{{ asset($news->imgUrl) }}" alt="" @unless ($loop->first) loading="lazy" @endunless>
                        <div class="news-card__body">
                            <p class="news-card__meta">
                                <time datetime="{{ $news->created_at->toDateString() }}">{{ $news->created_at->locale(app()->getLocale())->isoFormat('D MMM YYYY') }}</time>
                                <span>{{ __('news.reading_time', ['minutes' => $news->readingMinutes()]) }}</span>
                            </p>
                            <h2>{{ $news->title }}</h2>
                            <p class="news-card__excerpt">{{ $news->excerpt($loop->first ? 240 : 130) }}</p>
                            <span class="ui-more">{{ __('news.read') }} →</span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
@endsection
