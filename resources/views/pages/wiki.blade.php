@extends('layout')

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/reglement.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/wiki.css') }}">
@endsection

@section('content')
    <div class="standart-page">
        <div class="content wiki">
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
            <article class="text wiki-page">
                <h1 class="title">{{ $page->title }}</h1>
                {{-- Built by App\Wiki\WikiRenderer: raw HTML in the Markdown is escaped, tags come from an allow-list --}}
                {!! $content !!}
            </article>
        </div>
    </div>
@endsection
