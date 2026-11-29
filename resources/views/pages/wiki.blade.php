@extends('layout')

@section('title', $page->title)

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/wiki.css') }}">
@endsection

@php
    $viewerOn = in_array(config('progression.viewer'), ['fixture', 'api'], true);
    $treeUrl = $viewerOn ? route('progression') : url('/stages');
    $here = $page->path;
@endphp

@section('content')
    <div class="ui-wrap wiki-layout">
        <details class="wiki-side" open data-wiki-side>
            <summary>{{ __('wiki.pages') }}</summary>
            <nav class="wiki-side__tree" aria-label="{{ __('wiki.sections') }}">
                <a class="wiki-side__home" href="{{ url('/wiki') }}" @if ($here === 'index') aria-current="page" @endif>{{ __('wiki.title') }}</a>
                @foreach ($navigation as $section)
                    <h6><a href="{{ url('/wiki/' . $section['page']->path) }}" @if ($here === $section['page']->path) aria-current="page" @endif>{{ $section['page']->navTitle }}</a></h6>
                    <ul>
                        @foreach ($section['children'] as $child)
                            <li>
                                <a href="{{ url('/wiki/' . $child->path) }}" @if ($here === $child->path) aria-current="page" @endif>
                                    @if ($child->icon)<img src="{{ $iconUrl($child->icon) }}" alt="" width="22" height="22" loading="lazy">@else<i class="wiki-side__dot"></i>@endif
                                    <span>{{ $child->navTitle }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
            </nav>
        </details>
        <script>
            if (window.matchMedia('(max-width: 860px)').matches) document.querySelector('[data-wiki-side]').removeAttribute('open');
        </script>

        <article class="wiki-article">
            <x-ui.eyebrow>{{ __('wiki.eyebrow') }}@if ($parent && $parent->path !== 'index') · {{ $parent->navTitle }}@endif</x-ui.eyebrow>

            @if ($item)
                <x-ui.panel as="header" class="wiki-head">
                    <div class="wiki-head__art"><img src="{{ $iconUrl($item) }}" alt="" width="150" height="150"></div>
                    <div class="wiki-head__info">
                        <div class="wiki-head__title"><img src="{{ $iconUrl($item) }}" alt="" width="40" height="40"><h1>{{ $page->title }}</h1></div>
                        <div class="wiki-head__tags">
                            @if ($parent && $parent->path !== 'index')<span class="ui-tag wiki-tag--hot">{{ $parent->navTitle }}</span>@endif
                            @if ($unlock)<span class="ui-tag">{{ __('wiki.stage', ['number' => $unlock['stage']]) }}</span>@endif
                            @if ($mod)<span class="ui-tag">{{ $mod }}</span>@endif
                            @if ($size)<span class="ui-tag">{{ $size }}</span>@endif
                        </div>
                        {{-- From App\Wiki\WikiRenderer, escaped like the rest of the page --}}
                        @if ($lead)<p class="wiki-head__lead">{!! $lead !!}</p>@endif
                    </div>
                </x-ui.panel>
            @else
                <x-ui.panel as="header" lines class="wiki-head wiki-head--page">
                    <h1>{{ $page->title }}</h1>
                    @if ($lead)<p class="wiki-head__lead">{!! $lead !!}</p>@endif
                </x-ui.panel>
            @endif

            @if ($unlock)
                <x-ui.panel class="wiki-gate" data-wiki-unlock>
                    <x-ui.hex as="span"><x-ui.px-icon name="star" /></x-ui.hex>
                    <div class="wiki-gate__text">
                        <b>{{ __('wiki.unlocked_by', ['title' => $unlock['title']]) }}</b>
                        · {{ __('wiki.stage', ['number' => $unlock['stage']]) }}
                        @if ($unlock['items'] !== [])
                            · {{ __('wiki.to_deliver', ['items' => collect($unlock['items'])->map(fn ($entry) => $entry['count'] . ' ' . \App\Services\ProfileService::itemName($entry['item']))->implode(', ')]) }}
                        @endif
                    </div>
                    <x-ui.button :href="$treeUrl" variant="ghost" size="sm">{{ __('wiki.see_in_tree') }}</x-ui.button>
                </x-ui.panel>
            @endif

            <div class="wiki-page">
                {{-- Built by App\Wiki\WikiRenderer: raw HTML in the Markdown is escaped, tags come from an allow-list --}}
                @if ($recipes !== '')
                    <h2 id="recipe">{{ __('wiki.recipe_title') }}</h2>
                    {!! $recipes !!}
                @endif
                {!! $content !!}

                @if ($usedIn !== [])
                    <h2 id="used-in">{{ __('wiki.used_in.title') }}</h2>
                    <p>{{ __('wiki.used_in.lead') }}</p>
                    <table class="wiki-used">
                        <thead><tr><th>{{ __('wiki.used_in.result') }}</th><th class="wiki-used__ins-col">{{ __('wiki.used_in.ingredients') }}</th><th>{{ __('wiki.used_in.made_in') }}</th></tr></thead>
                        <tbody>
                            @foreach ($usedIn as $row)
                                <tr>
                                    <td>
                                        @if ($row['page'])
                                            <a class="wiki-item" href="{{ url('/wiki/' . $row['page']->path) }}"><img class="wiki-icon" src="{{ $iconUrl($row['result']) }}" alt="" width="26" height="26" loading="lazy"><span>{{ $row['name'] }}</span></a>
                                        @else
                                            <span class="wiki-item"><img class="wiki-icon" src="{{ $iconUrl($row['result']) }}" alt="" width="26" height="26" loading="lazy"><span>{{ $row['name'] }}</span></span>
                                        @endif
                                    </td>
                                    <td class="wiki-used__ins-col"><span class="wiki-used__ins">@foreach ($row['ingredients'] as $ingredient)<img class="wiki-icon" src="{{ $iconUrl($ingredient) }}" alt="" title="{{ \App\Services\ProfileService::itemName($ingredient) }}" width="24" height="24" loading="lazy">@endforeach</span></td>
                                    <td>{{ __('wiki.station.crafting') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </article>

        <nav class="wiki-toc" aria-label="{{ __('wiki.on_this_page') }}">
            @if ($headings !== [])
                <h6>{{ __('wiki.on_this_page') }}</h6>
                @foreach ($headings as $heading)
                    <a href="#{{ $heading['id'] }}">{{ $heading['title'] }}</a>
                @endforeach
            @endif
        </nav>
    </div>
@endsection
