{{-- The badge wall of a profile (spec 024): score, showcase picks for the owner, cards by category. --}}
<x-ui.panel as="section" class="profile-card profile-badges" id="badges" aria-labelledby="profile-badges-title" data-badge-wall>
    <header class="profile-card__h">
        <h2 class="ui-h3" id="profile-badges-title">{{ __('badges.wall.title') }}</h2>
        <a class="ui-eyebrow profile-more" href="{{ route('badges') }}">{{ __('badges.wall.all') }} →</a>
    </header>

    @if ($badges['private'])
        <p class="profile-empty">{{ __('badges.wall.private') }}</p>
    @else
        @php($cards = collect($badges['categories'])->flatten(1))
        <div class="profile-badges__sum">
            <div class="profile-badges__score">
                <b data-badge-score>{{ number_format($badges['score'], 0, __('common.number.decimal'), __('common.number.thousands')) }}</b>
                <span>{{ __('badges.wall.score') }}</span>
            </div>
            <p>
                {{ trans_choice('badges.wall.earned', $badges['earned'], ['count' => $badges['earned']]) }}
                @if ($badges['secrets_left'] > 0)
                    · {{ trans_choice('badges.wall.secrets_left', $badges['secrets_left'], ['count' => $badges['secrets_left']]) }}
                @endif
            </p>
            @if ($profile['is_owner'] && $badges['earned'] > 0)
                <p class="profile-badges__pick" data-badge-pick-status data-url="{{ route('profile.badges.showcase') }}" data-csrf="{{ csrf_token() }}"
                    data-max="{{ config('achievements.showcase_size') }}" data-failed="{{ __('badges.wall.pin_failed') }}"
                    data-template="{{ __('badges.wall.picked') }}" data-default="{{ __('badges.wall.picked_default') }}">
                    {{ $badges['picked'] === [] ? __('badges.wall.picked_default') : __('badges.wall.picked', ['count' => count($badges['picked']), 'max' => config('achievements.showcase_size')]) }}
                </p>
            @endif
        </div>

        <div class="profile-badges__tools">
            <div class="badges__chips" role="group" aria-label="{{ __('badges.categories_label') }}">
                <x-ui.chip :pressed="true" data-badge-filter="" :count="$cards->count()">{{ __('badges.all') }}</x-ui.chip>
                @foreach ($badges['categories'] as $category => $list)
                    <x-ui.chip data-badge-filter="{{ $category }}" :count="count($list)">{{ __('badges.categories.' . $category) }}</x-ui.chip>
                @endforeach
            </div>
            <label class="profile-badges__sort">
                <span>{{ __('badges.wall.sort') }}</span>
                <select class="ui-input" data-badge-sort>
                    @foreach (['catalogue', 'date', 'rarity'] as $sort)
                        <option value="{{ $sort }}">{{ __('badges.wall.sort_' . $sort) }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="badges__grid profile-badges__grid" data-badge-list>
            @foreach ($cards as $card)
                <x-badge-card :badge="$card" :pin="$profile['is_owner'] ? in_array($card['id'], $badges['picked'], true) : null" />
            @endforeach
        </div>

        @unless ($badges['rarity_shown'])
            <p class="badges__note">{{ __('badges.rarity_later', ['count' => config('achievements.rarity_min_eligible')]) }}</p>
        @endunless
    @endif
</x-ui.panel>
