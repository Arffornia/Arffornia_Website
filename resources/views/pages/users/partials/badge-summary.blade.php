{{-- The badge card of the profile sidebar (spec 024): score and the showcase, so the wall below is easy to find. --}}
<x-ui.panel as="section" class="profile-card profile-badge-sum" aria-labelledby="profile-badge-sum-title" data-badge-summary>
    <header class="profile-card__h">
        <h2 class="ui-h3" id="profile-badge-sum-title">{{ __('badges.wall.summary_title') }}</h2>
        @unless ($badges['private'])
            <a class="ui-eyebrow profile-more" href="#badges">{{ __('badges.wall.summary_open') }} ↓</a>
        @endunless
    </header>
    @if ($badges['private'])
        <p class="profile-empty profile-badge-sum__body">{{ __('badges.wall.private') }}</p>
    @else
        <div class="profile-badge-sum__body">
            <div class="profile-badges__score">
                <b>{{ number_format($badges['score'], 0, __('common.number.decimal'), __('common.number.thousands')) }}</b>
                <span>{{ __('badges.wall.score') }}</span>
            </div>
            @if ($badges['showcase'] !== [])
                <ul class="profile-badge-sum__list">
                    @foreach ($badges['showcase'] as $badge)
                        <li>
                            <a href="{{ route('badges.show', $badge['id']) }}">
                                <x-badge :badge="$badge" size="sm" aria-hidden="true" />
                                <span><b>{{ $badge['name'] }}</b><small class="badge-tier badge-tier--{{ $badge['tier'] }}">{{ __('badges.tiers.' . $badge['tier']) }}</small></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="profile-empty">{{ $profile['is_owner'] ? __('badges.wall.summary_empty') : __('badges.wall.summary_empty_other') }}</p>
            @endif
            <p class="profile-badge-sum__foot">
                {{ trans_choice('badges.wall.earned', $badges['earned'], ['count' => $badges['earned']]) }}
                · <a href="{{ route('badges') }}">{{ __('badges.wall.summary_catalogue') }}</a>
            </p>
        </div>
    @endif
</x-ui.panel>
