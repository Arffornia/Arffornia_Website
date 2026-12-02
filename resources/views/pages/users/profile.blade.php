@extends('layout')

@section('title', $user->name)

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/profile.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/badges.css') }}">
@endsection

@php
    $locale = app()->getLocale();
    $viewerOn = in_array(config('progression.viewer'), ['fixture', 'api'], true);
    $progressionUrl = $viewerOn ? route('progression.player', $user->name) : url('/stages/' . $user->uuid);
    $iconUrl = fn (string $item, int $size = 128) => url('/icons/' . $size . '/' . implode('/', array_map('rawurlencode', explode('/', str_replace(':', '/', str_contains($item, ':') ? $item : 'minecraft:' . $item)))) . '.png');
    $streak = $profile['streak'];
    $date = fn ($value) => \Illuminate\Support\Carbon::parse($value)->locale($locale)->isoFormat('ll');
@endphp

@section('content')
    <div class="ui-wrap profile">
        <section class="profile-banner ui-dark" aria-labelledby="profile-name">
            <div class="profile-banner__skin">
                <canvas class="skin_viewer" data-control="true" data-skin="{{ \App\Support\Skin::textureUrl($user->uuid, $user->name) }}" role="img" aria-label="{{ __('profile.skin_alt', ['name' => $user->name]) }}"></canvas>
            </div>

            <div class="profile-banner__over">
                <x-ui.eyebrow>{{ __('profile.kicker') }}</x-ui.eyebrow>
                <h1 class="profile-banner__name" id="profile-name" data-profile-name>{{ $user->name }}</h1>

                @if (! $badges['private'] && $badges['showcase'] !== [])
                    <ul class="profile-showcase" data-profile-showcase aria-label="{{ __('badges.wall.showcase') }}">
                        @foreach ($badges['showcase'] as $badge)
                            <li><a href="{{ route('badges.show', $badge['id']) }}" title="{{ $badge['name'] }}"><x-badge :badge="$badge" size="md" /></a></li>
                        @endforeach
                    </ul>
                @endif

                <div class="profile-banner__tags" data-profile-tags>
                    @foreach (array_unique(array_map(fn ($role) => strtolower(trim($role)), $user->getRoles())) as $role)
                        <span @class(['ui-tag', 'profile-tag--hot' => $role === 'admin'])>{{ \Illuminate\Support\Facades\Lang::has('profile.role.' . $role) ? __('profile.role.' . $role) : $role }}</span>
                    @endforeach
                    @if ($profile['stage'] !== null)
                        <span class="ui-tag">{{ __('profile.stage_tag', ['number' => $profile['stage']]) }}</span>
                    @endif
                    <span class="ui-tag">{{ $user->team ? __('profile.in_team') : __('profile.solo') }}</span>
                    @if ($profile['presence_visible'])
                        <span class="ui-tag" data-profile-online="{{ $profile['online'] ? 'true' : 'false' }}"><i @class(['profile-dot', 'profile-dot--on' => $profile['online']])></i>{{ $profile['online'] ? __('profile.online') : __('profile.offline') }}</span>
                    @endif
                </div>

                <dl class="profile-facts" data-profile-facts>
                    <div>
                        <dt>{{ __('profile.facts.team') }}</dt>
                        <dd>@if ($user->team)<x-ui.px-icon name="users" />{{ $user->team->name }}@else{{ __('profile.facts.no_team') }}@endif</dd>
                    </div>
                    <div>
                        <dt>{{ __('profile.facts.working_on') }}</dt>
                        <dd>{{ $profile['progress_visible'] ? ($profile['objective'] ?? __('profile.facts.nothing_targeted')) : __('profile.private') }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('profile.facts.joined') }}</dt>
                        <dd>{{ $user->created_at ? $date($user->created_at) : '-' }}</dd>
                    </div>
                    @if ($profile['presence_visible'])
                        <div>
                            <dt>{{ __('profile.facts.last_seen') }}</dt>
                            <dd>{{ $profile['last_seen'] ? $profile['last_seen']->locale($locale)->diffForHumans() : __('profile.facts.never_connected') }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt>{{ __('profile.facts.money') }}</dt>
                        <dd><x-number :value="$user->money" /></dd>
                    </div>
                    <div>
                        <dt>{{ __('profile.facts.progress_points') }}</dt>
                        <dd><x-number :value="$user->progress_point" /></dd>
                    </div>
                </dl>
            </div>

            <div class="profile-banner__acts">
                <x-ui.button variant="ghost" size="sm" data-profile-share data-copied="{{ __('profile.link_copied') }}" data-url="{{ url('/profile/' . rawurlencode($user->name)) }}">{{ __('profile.share') }}</x-ui.button>
                @if ($profile['progress_visible'])
                    <x-ui.button :href="$progressionUrl" size="sm">{{ $profile['is_owner'] ? __('profile.my_progression') : __('profile.see_progression') }}</x-ui.button>
                @endif
            </div>
        </section>

        <x-profile.tabs :user="$user" current="overview" :progress-visible="$profile['progress_visible']" :settings="(bool) ($privacy || $rankings || $online || $badgesSwitch)" />

        <div class="profile-tiles">
            <x-ui.stat-tile :label="__('profile.tiles.streak')" icon="flame" :value="$streak['day_streak']" :unit="trans_choice('profile.tiles.streak_unit', $streak['day_streak'])" />
            <x-ui.stat-tile :label="__('profile.tiles.best_streak')" icon="trophy" :value="$streak['best_streak']" :unit="trans_choice('profile.tiles.best_unit', $streak['best_streak'])" />
            <x-ui.stat-tile :label="__('profile.tiles.stage')" icon="cube" :value="$profile['stage'] ?? '-'" :unit="$profile['stage'] === null ? __('profile.private') : __('profile.tiles.stage_unit', ['total' => max($profile['stage_total'], $profile['stage'])])" />
            <x-ui.stat-tile :label="__('profile.tiles.keys')" icon="key" :value="$profile['keys_waiting']" :unit="__('profile.tiles.keys_unit')" />
        </div>

        <div class="profile-grid">
            <div class="profile-col">
                <x-ui.panel as="section" class="profile-card" aria-labelledby="profile-week-title">
                    <header class="profile-card__h">
                        <h2 class="ui-h3" id="profile-week-title">{{ __('profile.week.title') }}</h2>
                        <small>{{ __('profile.week.hint') }}</small>
                    </header>
                    <ol class="profile-week" data-streak-week>
                        @foreach ($streak['week'] as $day)
                            @php
                                $keys = collect($day['contents'])->where('type', 'key');
                                $bonus = $keys->firstWhere('crate', '!=', 'arffornia:streak');
                                $icon = match (true) {
                                    $bonus !== null && $bonus['crate'] === 'arffornia:vote' => 'vkey',
                                    $bonus !== null => 'lkey',
                                    $keys->isNotEmpty() => 'key',
                                    default => 'crate',
                                };
                                $boxes = collect($day['contents'])->where('type', 'lucky_box')->sum('count');
                                $short = $bonus !== null
                                    ? __('profile.week.bonus_key', ['crate' => \App\Rewards\RewardLabel::crateName($bonus['crate'])])
                                    : ($keys->isNotEmpty() ? trans_choice('profile.week.keys', $keys->sum('count')) : ($boxes > 0 ? trans_choice('profile.week.boxes', $boxes) : \App\Rewards\RewardLabel::of($day['contents'][0] ?? ['type' => 'perk'])));
                            @endphp
                            <li @class(['profile-day', 'profile-day--done' => $day['done'], 'profile-day--today' => $day['today']]) data-day="{{ $day['day'] }}"
                                title="{{ collect($day['contents'])->map(fn ($entry) => \App\Rewards\RewardLabel::of($entry))->implode(', ') }}">
                                <span class="profile-day__hex">
                                    <x-ui.px-icon :name="$icon" />
                                    @if ($day['done'])<x-ui.px-icon name="check" class="profile-day__check" />@endif
                                </span>
                                <span class="profile-day__name">{{ $day['today'] ? __('profile.week.today') : ucfirst($day['date']->locale($locale)->isoFormat('ddd')) }}</span>
                                <small>{{ $day['done'] ? __('profile.week.claimed') : $short }}</small>
                            </li>
                        @endforeach
                    </ol>
                    <p class="profile-week__claim">{{ $streak['today_claimed'] ? __('profile.week.claimed_today') : __('profile.week.claim_hint') }}</p>

                    @if ($profile['heatmap'])
                        <div class="profile-heat" role="img" aria-label="{{ __('profile.heatmap.label') }}">
                            @foreach ($profile['heatmap']['weeks'] as $week)
                                <div class="profile-heat__week">
                                    @foreach ($week as $cell)
                                        @if ($cell === null)
                                            <i class="profile-heat__day profile-heat__day--future"></i>
                                        @else
                                            <i class="profile-heat__day profile-heat__day--l{{ $cell['level'] }}" title="{{ __('profile.heatmap.day', ['date' => $date($cell['date']), 'minutes' => $cell['minutes']]) }}"></i>
                                        @endif
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                        <div class="profile-heat__foot">
                            <span>{{ trans_choice('profile.heatmap.summary', $profile['heatmap']['days_played']) }}</span>
                            <span class="profile-heat__legend">{{ __('profile.heatmap.less') }} <i class="profile-heat__day profile-heat__day--l0"></i><i class="profile-heat__day profile-heat__day--l1"></i><i class="profile-heat__day profile-heat__day--l2"></i><i class="profile-heat__day profile-heat__day--l3"></i> {{ __('profile.heatmap.more') }}</span>
                        </div>
                    @endif
                </x-ui.panel>

                <x-ui.panel as="section" class="profile-card" aria-labelledby="profile-next-title">
                    <header class="profile-card__h">
                        <h2 class="ui-h3" id="profile-next-title">{{ __('profile.next.title') }}</h2>
                        @if ($profile['progress_visible'])
                            <a class="ui-eyebrow profile-more" href="{{ $progressionUrl }}">{{ __('profile.next.open_tree') }} →</a>
                        @endif
                    </header>
                    <div class="profile-rows" data-profile-next>
                        @if ($profile['module'])
                            @php($module = $profile['module'])
                            <div class="profile-mil">
                                <x-ui.hex as="span" size="lg"><x-ui.px-icon name="crate" /></x-ui.hex>
                                <div class="profile-mil__body">
                                    <b>{{ __('profile.next.module', ['number' => $module['stage']]) }}</b>
                                    <small>{{ __('profile.next.module_hint') }}</small>
                                    <div class="profile-mil__bars">
                                        @foreach ($module['items'] as $item)
                                            <x-ui.progress :current="$item['delivered']" :max="$item['count']"
                                                :label="\App\Services\ProfileService::itemName($item['item'])"
                                                :value="__('profile.next.delivered', ['done' => number_format($item['delivered'], 0, __('common.number.decimal'), __('common.number.thousands')), 'total' => number_format($item['count'], 0, __('common.number.decimal'), __('common.number.thousands'))])" />
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endif
                        @foreach ($profile['next'] as $milestone)
                            <div class="profile-mil" data-milestone="{{ $milestone['key'] }}">
                                <x-ui.hex as="span" size="lg">
                                    @if ($milestone['item'])<img src="{{ $iconUrl($milestone['item']) }}" alt="" width="32" height="32" loading="lazy">@else<x-ui.px-icon name="star" />@endif
                                </x-ui.hex>
                                <div class="profile-mil__body">
                                    <b>{{ $milestone['title'] }}</b>
                                    @if ($milestone['targeted'])<span class="profile-mil__tgt">{{ __('profile.next.targeted') }}</span>@endif
                                    <small>
                                        @if ($milestone['items'] !== [])
                                            {{ collect($milestone['items'])->map(fn ($item) => $item['count'] . ' ' . \App\Services\ProfileService::itemName($item['item']))->implode(', ') }} ·
                                        @endif
                                        {{ __('profile.next.stage', ['number' => $milestone['stage']]) }}
                                    </small>
                                </div>
                            </div>
                        @endforeach
                        @if (! $profile['module'] && $profile['next'] === [])
                            <p class="profile-empty">{{ $profile['progress_visible'] ? __('profile.next.none') : __('profile.next.hidden') }}</p>
                        @endif
                    </div>
                </x-ui.panel>
            </div>

            <div class="profile-col">
                @include('pages.users.partials.badge-summary')

                @if ($privacy || $rankings || $online || $badgesSwitch)
                    <x-ui.panel as="section" lines class="profile-card profile-privacy" id="privacy" aria-labelledby="profile-privacy-title">
                        <header class="profile-card__h">
                            <h2 class="ui-h3" id="profile-privacy-title">{{ __('profile.privacy.title') }}</h2>
                            <small>{{ $profile['is_owner'] ? __('profile.privacy.only_you') : __('profile.privacy.admin') }}</small>
                        </header>
                        <div class="profile-rows">
                            @if ($privacy)
                                <x-privacy-switch :privacy="$privacy" />
                            @endif
                            @if ($online)
                                <x-privacy-switch :privacy="$online" :label="__('profile.privacy.online_label')" :hint="__('profile.privacy.online_hint')" data-online-switch />
                            @endif
                            @if ($rankings)
                                <x-privacy-switch :privacy="$rankings" :label="__('profile.rankings_label')" :hint="__('profile.rankings_hint')" data-rankings-switch />
                            @endif
                            @if ($badgesSwitch)
                                <x-privacy-switch :privacy="$badgesSwitch" :label="__('badges.wall.switch_label')" :hint="__('badges.wall.switch_hint')" data-badges-switch />
                            @endif
                        </div>
                    </x-ui.panel>
                @endif

                <x-ui.panel as="section" class="profile-card" aria-labelledby="profile-recent-title">
                    <header class="profile-card__h">
                        <h2 class="ui-h3" id="profile-recent-title">{{ __('profile.recent.title') }}</h2>
                    </header>
                    <ul class="profile-feed" data-profile-recent>
                        @forelse ($profile['recent'] as $event)
                            <li>
                                @if ($event['item'])
                                    <img src="{{ $iconUrl($event['item']) }}" alt="" width="34" height="34" loading="lazy">
                                @else
                                    <x-ui.px-icon :name="$event['type'] === 'stage_opened' ? 'trophy' : 'star'" />
                                @endif
                                <span>{!! match ($event['type']) {
                                    'module_delivered' => __('profile.recent.delivered', ['count' => e($event['count']), 'item' => e(\App\Services\ProfileService::itemName((string) $event['item']))]),
                                    'milestone_completed' => __('profile.recent.completed', ['title' => e($event['title'])]),
                                    default => __('profile.recent.stage_opened', ['number' => e($event['stage'])]),
                                } !!}</span>
                                <time datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->locale($locale)->shortRelativeToNowDiffForHumans() }}</time>
                            </li>
                        @empty
                            <li class="profile-empty">{{ $profile['progress_visible'] ? __('profile.recent.none') : __('profile.next.hidden') }}</li>
                        @endforelse
                    </ul>
                </x-ui.panel>

                @if ($profile['is_owner'])
                    <form class="profile-logout" action="/profile/logout" method="POST">
                        @csrf
                        <x-ui.button type="submit" variant="ghost" size="sm">{{ __('profile.logout') }}</x-ui.button>
                    </form>
                @endif
            </div>
        </div>

        @include('pages.users.partials.badge-wall')
    </div>
@endsection

@section('script')
    @vite(['resources/js/skinviewer.js', 'resources/js/profile.ts', 'resources/js/badges.ts'])
@endsection
