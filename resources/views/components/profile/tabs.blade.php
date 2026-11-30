{{-- The profile tab bar, the same on the overview, stats and team pages. --}}
@props(['user', 'current', 'progressVisible' => true, 'settings' => false])

@php
    $viewerOn = in_array(config('progression.viewer'), ['fixture', 'api'], true);
    $overviewUrl = url('/profile/' . rawurlencode($user->name));
    $progressionUrl = $viewerOn ? route('progression.player', $user->name) : url('/stages/' . $user->uuid);
@endphp
<nav class="profile-tabs" aria-label="{{ __('profile.tabs.label') }}">
    <a href="{{ $overviewUrl }}" @if ($current === 'overview') aria-current="page" @endif>{{ __('profile.tabs.overview') }}</a>
    @if ($progressVisible)
        <a href="{{ $progressionUrl }}">{{ __('profile.tabs.progression') }}</a>
        @if ($viewerOn)
            <a href="{{ route('progression.player.stats', $user->name) }}" @if ($current === 'stats') aria-current="page" @endif>{{ __('profile.tabs.stats') }}</a>
            @if ($user->team)
                <a href="{{ route('progression.player.team', $user->name) }}" @if ($current === 'team') aria-current="page" @endif>{{ __('profile.tabs.team') }}</a>
            @endif
        @endif
    @endif
    <a href="{{ $current === 'overview' ? '#badges' : $overviewUrl . '#badges' }}">{{ __('profile.tabs.badges') }}</a>
    @if ($settings)
        <a href="{{ $current === 'overview' ? '#privacy' : $overviewUrl . '#privacy' }}">{{ __('profile.tabs.settings') }}</a>
    @endif
</nav>
