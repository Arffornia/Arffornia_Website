{{-- A badge with its text: name, description or hint, tier, date, rarity and the progress to the next level. --}}
@props(['badge', 'href' => true, 'pin' => null])

@php
    $locale = app()->getLocale();
    $date = $badge['unlocked_at'] ? \Illuminate\Support\Carbon::parse($badge['unlocked_at'])->locale($locale)->isoFormat('ll') : null;
    $link = $href && ! $badge['masked'] && $badge['visibility'] !== 'secret' ? route('badges.show', $badge['id']) : null;
@endphp
<article {{ $attributes->merge(['class' => 'badge-card' . ($badge['earned'] ? ' is-earned' : ' is-locked')]) }}
    data-badge="{{ $badge['id'] }}" data-category="{{ $badge['category'] }}" data-earned="{{ $badge['earned'] ? 1 : 0 }}"
    data-date="{{ $badge['unlocked_at'] ?? '' }}" data-share="{{ $badge['share'] ?? '' }}" data-points="{{ $badge['points'] }}">
    <x-badge :badge="$badge" size="md" aria-hidden="true" />
    <div class="badge-card__body">
        <h3 class="badge-card__name">
            @if ($link)<a href="{{ $link }}">{{ $badge['name'] }}</a>@else{{ $badge['masked'] ? __('badges.hidden_name') : $badge['name'] }}@endif
        </h3>
        <p class="badge-card__desc">{{ $badge['masked'] ? ($badge['hint'] ?? __('badges.hidden_hint')) : $badge['description'] }}</p>
        <p class="badge-card__meta">
            <span class="badge-tier badge-tier--{{ $badge['tier'] }}">{{ __('badges.tiers.' . $badge['tier']) }}@if ($badge['series']) {{ \App\Achievements\AchievementDocument::roman($badge['level']) }}@endif</span>
            <span>{{ trans_choice('badges.points', $badge['points'], ['count' => $badge['points']]) }}</span>
            @if ($badge['band'] !== null)
                <span class="badge-band badge-band--{{ $badge['band'] }}" title="{{ __('badges.share', ['value' => $badge['share_label']]) }}">{{ __('badges.bands.' . $badge['band']) }} · {{ $badge['share_label'] }}</span>
            @endif
            @if ($date)<span>{{ $date }}</span>@endif
        </p>
        @if ($badge['retired'])
            <p class="badge-card__note">{{ $badge['window'] ? __('badges.retired_dated', ['from' => \Illuminate\Support\Carbon::parse($badge['window']['from'])->locale($locale)->isoFormat('ll'), 'until' => \Illuminate\Support\Carbon::parse($badge['window']['until'])->locale($locale)->isoFormat('ll')]) : __('badges.retired') }}</p>
        @elseif ($badge['window'])
            <p class="badge-card__note">{{ __('badges.window', ['from' => \Illuminate\Support\Carbon::parse($badge['window']['from'])->locale($locale)->isoFormat('ll'), 'until' => \Illuminate\Support\Carbon::parse($badge['window']['until'])->locale($locale)->isoFormat('ll')]) }}</p>
        @endif
        @if ($badge['progress'])
            <x-ui.progress size="sm" :current="$badge['progress']['value']" :max="$badge['progress']['target']"
                :label="$badge['earned'] ? __('badges.next_level', ['level' => \App\Achievements\AchievementDocument::roman($badge['next_level'])]) : __('badges.progress')" />
        @endif
    </div>
    @if ($pin !== null && $badge['earned'])
        <button type="button" class="badge-card__pin" data-badge-pin="{{ $badge['id'] }}" aria-pressed="{{ $pin ? 'true' : 'false' }}"
            title="{{ __('badges.wall.pin') }}"><x-ui.px-icon name="star" /><span class="ui-visually-hidden">{{ __('badges.wall.pin') }}</span></button>
    @endif
</article>
