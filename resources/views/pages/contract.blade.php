@extends('layout')

@section('title', __('contract.eyebrow'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/contract-block.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/contract.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page contract-head">
        <x-ui.page-head :eyebrow="__('nav.server')" :title="__('contract.eyebrow')" :lead="__('contract.empty_text')" />
    </div>

    <x-contract-block :board="$board" />

    <section class="ui-sec contract-archive" aria-labelledby="contract-archive" id="archive">
        <div class="ui-wrap">
            <x-ui.section-head id="contract-archive" :eyebrow="__('contract.eyebrow')" :title="__('contract.archive.title')" :lead="__('contract.archive.lead')" />
            @if ($archive->total() === 0)
                <x-ui.panel class="ui-empty"><x-ui.hex as="span"><x-ui.px-icon name="crate" /></x-ui.hex><p>{{ __('contract.archive.empty') }}</p></x-ui.panel>
            @else
                <ul class="contract-archive__list">
                    @foreach ($archive as $past)
                        <x-ui.panel as="li" data-contract-past="{{ $past->id }}">
                            <img src="{{ \App\Services\ProfileService::iconUrl($past->icon) }}" alt="" width="40" height="40" loading="lazy">
                            <div>
                                <h3 class="ui-h3">{{ $past->text('name') }}</h3>
                                <p>{{ trans_choice('contract.archive.shares', $past->delivered) }} · {{ trans_choice('contract.archive.players', (int) $past->players_count) }}</p>
                            </div>
                            <time datetime="{{ $past->completed_at->toDateString() }}">{{ \App\Contracts\ContractCalendar::local($past->completed_at)->locale(app()->getLocale())->isoFormat('ll') }}</time>
                        </x-ui.panel>
                    @endforeach
                </ul>
                @if ($archive->hasPages())
                    <nav class="contract-archive__pages" aria-label="{{ __('contract.archive.pages') }}">
                        @if (! $archive->onFirstPage())<x-ui.button :href="$archive->previousPageUrl() . '#archive'" variant="ghost" size="sm">← {{ __('contract.archive.newer') }}</x-ui.button>@endif
                        @if ($archive->hasMorePages())<x-ui.button :href="$archive->nextPageUrl() . '#archive'" variant="ghost" size="sm">{{ __('contract.archive.older') }} →</x-ui.button>@endif
                    </nav>
                @endif
            @endif
        </div>
    </section>
@endsection
