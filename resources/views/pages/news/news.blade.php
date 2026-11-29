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
                <x-ui.eyebrow>{{ __('news.eyebrow') }} · <time datetime="{{ $news->created_at->toDateString() }}">{{ $news->created_at->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</time></x-ui.eyebrow>
                <h1 class="ui-h1">{{ $news->title }}</h1>
            </div>
        </header>

        <x-ui.panel as="article" class="ui-prose news-body">
            <p class="news-body__date" id="date">{{ __('news.published_on', ['date' => $news->created_at->format('d/m/Y')]) }}</p>
            <div id="text">{!! \App\Support\HtmlSanitizer::clean($news->content) !!}</div>
        </x-ui.panel>

        <p class="news-back"><a class="ui-more" href="{{ url('/news') }}">← {{ __('news.back') }}</a></p>
    </div>
@endsection
