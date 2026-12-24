{{-- The player's active path (spec 027), read-only: level, points and the next quests. Params: $path, $profile. --}}
<x-ui.panel as="section" class="profile-card profile-path" aria-labelledby="profile-path-title" data-profile-path>
    <header class="profile-card__h">
        <h2 class="ui-h3" id="profile-path-title">{{ $path['name'] ?? __('profile.path.title') }}</h2>
        @if ($path)
            <small>{{ __('profile.path.level', ['level' => $path['level'], 'max' => $path['max_level']]) }}</small>
        @endif
    </header>
    @if (! $path)
        <p class="profile-empty">{{ $profile['is_owner'] ? __('profile.path.none') : __('profile.path.none_other') }}</p>
    @else
        <div class="profile-path__level">
            <x-ui.progress :current="$path['xp']" :max="$path['next_level_xp'] ?? max($path['xp'], 1)" :label="$path['title']"
                :value="$path['next_level_xp'] === null ? trans_choice('profile.path.points', $path['xp'], ['count' => $path['xp']]) : __('profile.path.points_next', ['done' => $path['xp'], 'total' => $path['next_level_xp']])" />
        </div>
        @if ($path['quests'] !== null)
            <h3 class="profile-path__sub">{{ __('profile.path.quests') }}</h3>
            @if ($path['quests'] === [])
                <p class="profile-empty">{{ __('profile.path.no_quest') }}</p>
            @else
                <ul class="profile-path__quests">
                    @foreach ($path['quests'] as $quest)
                        <li data-quest="{{ $quest['key'] }}">
                            <b>{{ $quest['name'] }}</b>
                            <span>{{ $quest['description'] }}</span>
                            <small>{{ __('profile.path.gain', ['points' => $quest['xp']]) }}@if ($quest['arffs'] > 0) · {{ __('profile.path.gain_arffs', ['arffs' => $quest['arffs']]) }}@endif</small>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($profile['is_owner'])
                <p class="profile-path__foot">
                    @if ($path['open'] > count($path['quests'])){{ trans_choice('profile.path.more', $path['open'] - count($path['quests'])) }} @endif{{ __('profile.path.in_game') }}
                </p>
            @endif
        @endif
    @endif
</x-ui.panel>
