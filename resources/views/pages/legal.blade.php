@extends('layout')

@section('title', __("legal.$page.title"))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/text-pages.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page text-page">
        {{-- The text lives in lang/{en,fr}/legal.php; $page is notice, privacy or terms --}}
        <x-ui.page-head :eyebrow="__('legal.eyebrow')" :title="__('legal.' . $page . '.title')" :lead="__('legal.updated', ['date' => $updated])" />

        <x-ui.panel class="ui-prose legal-page text-page__card">
            @foreach (__("legal.$page.sections", ['older_crash_reports' => config('crash_reports.prune_older_rows') ? '' : ' '.__('legal.older_crash_reports')]) as $section)
                <h2 @if ($loop->first) class="text-page__first" @endif>{{ $section['title'] }}</h2>
                @foreach ($section['paragraphs'] ?? [] as $paragraph)
                    <p>{{ $paragraph }}</p>
                @endforeach
                @if (!empty($section['items']))
                    <ul>
                        @foreach ($section['items'] as $item)
                            <li><p>{{ $item }}</p></li>
                        @endforeach
                    </ul>
                @endif
            @endforeach

            @if ($page === 'terms')
                <p><a href="{{ url('/reglement') }}">{{ __('legal.terms.rules_link') }}</a></p>
            @endif
        </x-ui.panel>
    </div>
@endsection
