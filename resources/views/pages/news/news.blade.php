@extends('layout')

@section('title', $news->title)

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/news/news.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page news-page">
        <header class="news-hero ui-dark">
            <img class="news-hero__img" src="{{ asset($news->imgUrl) }}" alt="">
            <div class="news-hero__text">
                <x-ui.eyebrow>{{ __('news.eyebrow') }}</x-ui.eyebrow>
                <h1 class="ui-h1">{{ $news->title }}</h1>
                <p class="news-byline">
                    <span>{{ __('news.author') }}</span>
                    <time datetime="{{ $news->created_at->toDateString() }}">{{ $news->created_at->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</time>
                    <span>{{ __('news.reading_time', ['minutes' => $news->readingMinutes()]) }}</span>
                </p>
            </div>
        </header>

        <x-ui.panel as="article" class="ui-prose news-body">
            {!! \App\Support\HtmlSanitizer::clean($news->content) !!}
        </x-ui.panel>

        @if ($newer || $older)
            <nav class="news-pager" aria-label="{{ __('news.more') }}">
                @foreach (['newer' => $newer, 'older' => $older] as $direction => $item)
                    @if ($item)
                        <a class="ui-panel news-pager__link news-pager__link--{{ $direction }}" href="{{ url('news/' . $item->id) }}">
                            <img src="{{ asset($item->imgUrl) }}" alt="" loading="lazy">
                            <span>
                                <small>{{ $direction === 'newer' ? '← ' . __('news.newer') : __('news.older') . ' →' }}</small>
                                <b>{{ $item->title }}</b>
                            </span>
                        </a>
                    @endif
                @endforeach
            </nav>
        @endif

        <p class="news-back"><a class="ui-more" href="{{ url('/news') }}">← {{ __('news.back') }}</a></p>
    </div>
@endsection
