@extends('layout')

@section('title', __('nav.rules'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/text-pages.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page text-page">
        <x-ui.page-head :eyebrow="__('rules.eyebrow')" :title="rtrim(__('rules.title'), ' :')" :lead="__('rules.lead')" />

        {{-- The rules text lives in lang/{en,fr}/rules.php; "IV - Chat:" titles become a numbered hexagon and a title --}}
        <div class="text-page__sections">
            @foreach (__('rules.sections') as $section)
                @php(preg_match('/^([IVXLC]+)\s*[-–]\s*(.+?)\s*:?$/u', $section['title'], $numbered))
                <x-ui.panel as="section" @class(['ui-prose', 'text-page__card'])>
                    <h2 class="ui-numhead">
                        @if ($numbered)<x-ui.hex as="span">{{ $numbered[1] }}</x-ui.hex>@endif
                        <span>{{ $numbered[2] ?? rtrim($section['title'], ' :') }}</span>
                    </h2>
                    <ul>
                        @foreach ($section['items'] as $rule)
                            <li>
                                <p>{{ is_array($rule) ? $rule['text'] : $rule }}</p>
                                @if (is_array($rule) && !empty($rule['sub']))
                                    <ul>
                                        @foreach ($rule['sub'] as $subRule)
                                            <li><p>{{ $subRule }}</p></li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </x-ui.panel>
            @endforeach
        </div>
    </div>
@endsection
