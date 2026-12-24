@extends('layout')

@section('title', __('play.title'))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/text-pages.css') }}">
@endsection

@section('content')
    <div class="ui-wrap ui-page text-page">
        <x-ui.page-head :eyebrow="__('play.eyebrow')" :title="__('play.title')" :lead="__('play.lead')" />

        <div class="text-page__sections">
            @if ($privateBeta)
                <x-ui.panel as="section" class="ui-prose text-page__card" id="invite">
                    <h2>{{ __('play.invite.title') }}</h2>
                    <p>{{ __('play.invite.text') }}</p>
                    <div class="text-page__actions">
                        <x-ui.button :href="config('site.discord_url')" variant="ghost">{{ __('play.invite.discord') }}</x-ui.button>
                    </div>
                </x-ui.panel>
            @endif

            <x-ui.panel as="section" class="ui-prose text-page__card" id="download">
                <h2>{{ __('play.download.title') }}</h2>
                <p>{{ __('play.download.text') }}</p>

                <h3>{{ __('play.windows.title') }}</h3>
                <div class="text-page__actions">
                    <x-ui.button :href="$downloads['windows']">{{ __('play.download.windows') }}</x-ui.button>
                </div>
                <p>{{ __('play.windows.why') }}</p>
                <ol>
                    @foreach (__('play.windows.steps') as $step)
                        <li><p>{{ $step }}</p></li>
                    @endforeach
                </ol>

                <h3>{{ __('play.linux.title') }}</h3>
                <div class="text-page__actions">
                    <x-ui.button :href="$downloads['linux_deb']" variant="ghost">{{ __('play.download.linux_deb') }}</x-ui.button>
                    <x-ui.button :href="$downloads['linux_appimage']" variant="ghost">{{ __('play.download.linux_appimage') }}</x-ui.button>
                </div>
                <p>{{ __('play.linux.deb') }}</p>
                <p>{{ __('play.linux.appimage') }}</p>

                <h3>{{ __('play.mac.title') }}</h3>
                <div class="text-page__actions">
                    <x-ui.button :href="$downloads['mac_arm']" variant="ghost">{{ __('play.download.mac_arm') }}</x-ui.button>
                    <x-ui.button :href="$downloads['mac_intel']" variant="ghost">{{ __('play.download.mac_intel') }}</x-ui.button>
                </div>
                <p>{{ __('play.mac.text') }} <a href="{{ route('faq') }}#mac">{{ __('play.mac.link') }}</a></p>
            </x-ui.panel>

            <x-ui.panel as="section" class="ui-prose text-page__card" id="start">
                <h2>{{ __('play.start.title') }}</h2>
                <ol>
                    @foreach (__('play.start.steps') as $step)
                        <li><p>{{ $step }}</p></li>
                    @endforeach
                </ol>
            </x-ui.panel>

            <x-ui.panel as="section" class="ui-prose text-page__card" id="team">
                <h2>{{ __('play.team.title') }}</h2>
                <p>{{ __('play.team.text') }}</p>
                <ol>
                    @foreach (__('play.team.steps') as $step)
                        <li><p>{{ $step }}</p></li>
                    @endforeach
                </ol>
            </x-ui.panel>

            <x-ui.panel as="section" class="ui-prose text-page__card" id="site">
                <h2>{{ __('play.site.title') }}</h2>
                @auth
                    <p>{{ __('play.site.linked', ['name' => auth()->user()->name]) }}</p>
                    <div class="text-page__actions">
                        <x-ui.button :href="route('progression')" variant="ghost">{{ __('play.site.progression') }}</x-ui.button>
                    </div>
                @else
                    <p>{{ __('play.site.guest') }}</p>
                    <div class="text-page__actions">
                        <x-ui.button :href="route('login')" variant="ghost">{{ __('nav.login') }}</x-ui.button>
                    </div>
                @endauth
            </x-ui.panel>
        </div>
    </div>
@endsection
