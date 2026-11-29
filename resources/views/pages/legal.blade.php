@extends('layout')

@section('extraHead')
@endsection

@section('content')
    <div class="ui-wrap ui-page">
        <x-ui.panel class="ui-prose legal-page">
                {{-- The text lives in lang/{en,fr}/legal.php; $page is notice, privacy or terms --}}
                <h1>{{ __("legal.$page.title") }}</h1>
                <p>{{ __('legal.updated', ['date' => $updated]) }}</p>

                @foreach (__("legal.$page.sections") as $section)
                    <h2>{{ $section['title'] }}</h2>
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
