@extends('layout')

@section('title', __('faq.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/text-pages.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page text-page">
        {{-- The text lives in lang/{en,fr}/faq.php --}}
        <x-ui.page-head :eyebrow="__('faq.eyebrow')" :title="__('faq.title')" :lead="__('faq.lead')" />

        <div class="text-page__sections legal-page">
            @foreach (__('faq.entries') as $entry)
                <x-ui.panel as="section" class="ui-prose text-page__card" id="{{ $entry['id'] }}">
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
                </x-ui.panel>
            @endforeach
        </div>
    </div>
@endsection
