@extends('layout')

@section('title', __('news.all'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/news/news.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page">
        <x-ui.page-head :eyebrow="__('news.eyebrow')" :title="__('news.all')" :lead="__('news.lead')" />

        <div class="news-grid">
            @foreach ($newsList as $news)
                <a @class(['ui-panel', 'news-card', 'news-card--lead' => $loop->first]) href="{{ url('news/' . $news->id) }}" title="{{ __('news.show_news') }}">
                    <img class="news-card__img" src="{{ asset($news->imgUrl) }}" alt="" loading="lazy">
                    <div class="news-card__body">
                        <time datetime="{{ $news->created_at->toDateString() }}">{{ $news->created_at->locale(app()->getLocale())->isoFormat('D MMM YYYY') }}</time>
                        <h2>{{ $news->title }}</h2>
                        <p>{{ Str::limit(strip_tags($news->content), $loop->first ? 220 : 110) }}</p>
                        <span class="ui-more">{{ __('news.read') }} →</span>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
@endsection
