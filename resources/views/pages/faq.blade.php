@extends('layout')

@section('extraHead')
@endsection

@section('content')
    <div class="ui-wrap ui-page">
        <x-ui.panel class="ui-prose legal-page">
                {{-- The text lives in lang/{en,fr}/faq.php --}}
                <h1>{{ __('faq.title') }}</h1>

                @foreach (__('faq.entries') as $entry)
                    <section id="{{ $entry['id'] }}">
                        <h2><a href="#{{ $entry['id'] }}">{{ $entry['question'] }}</a></h2>
                        @foreach ($entry['paragraphs'] ?? [] as $paragraph)
                            <p>{{ $paragraph }}</p>
                        @endforeach
                        @if (!empty($entry['steps']))
                            <ol>
                                @foreach ($entry['steps'] as $step)
                                    <li><p>{{ $step }}</p></li>
                                @endforeach
                            </ol>
                        @endif
                        @if (!empty($entry['notes']))
                            <ul>
                                @foreach ($entry['notes'] as $note)
                                    <li><p>{{ $note }}</p></li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endforeach
        </x-ui.panel>
    </div>
@endsection
