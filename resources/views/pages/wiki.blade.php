@extends('layout')

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/wiki.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page">
        <x-ui.panel class="wiki">
            <nav class="wiki-nav" aria-label="{{ __('wiki.sections') }}">
                <a class="wiki-nav-home" href="{{ url('/wiki') }}">{{ __('wiki.title') }}</a>
                @foreach ($navigation as $section)
                    <a href="{{ url('/wiki/' . $section['page']->path) }}">{{ $section['page']->navTitle }}</a>
                    <ul>
                        @foreach ($section['children'] as $child)
                            <li><a href="{{ url('/wiki/' . $child->path) }}">{{ $child->navTitle }}</a></li>
                        @endforeach
                    </ul>
                @endforeach
            </nav>
            <article class="ui-prose wiki-page">
                <h1>{{ $page->title }}</h1>
                {{-- Built by App\Wiki\WikiRenderer: raw HTML in the Markdown is escaped, tags come from an allow-list --}}
                {!! $content !!}
            </article>
        </x-ui.panel>
    </div>
@endsection
