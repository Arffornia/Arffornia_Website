@extends('layout')

@section('content')
    <div class="ui-wrap ui-page">
        <x-ui.panel class="ui-prose">
            <h1>{{ __('rules.title') }}</h1>

            {{-- The rules text lives in lang/{en,fr}/rules.php --}}
            @foreach (__('rules.sections') as $section)
                <h2>{{ $section['title'] }}</h2>
                <ul>
                    @foreach ($section['items'] as $rule)
                        <li>
                            <p>{{ is_array($rule) ? $rule['text'] : $rule }}</p>
                        </li>
                        @if (is_array($rule) && !empty($rule['sub']))
                            <ul>
                                @foreach ($rule['sub'] as $subRule)
                                    <li>
                                        <p>{{ $subRule }}</p>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endforeach
                </ul>
            @endforeach
        </x-ui.panel>
    </div>
@endsection
@section('script')
@endsection
