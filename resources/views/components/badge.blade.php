{{--
    A badge medal (spec 024): the item icon in a hexagonal frame of its tier (copper, iron, gold, animated diamond).
    Not earned: grey. Hidden and not earned: a question mark. $badge is a BadgeService card.
--}}
@props(['badge', 'size' => 'md'])

<span {{ $attributes->merge(['class' => 'badge badge--' . $badge['tier'] . ' badge--' . $size . ($badge['earned'] ? '' : ' is-locked')]) }}
    @if (! $attributes->has('aria-hidden')) role="img" aria-label="{{ $badge['masked'] ? __('badges.hidden_name') : $badge['name'] }} · {{ __('badges.tiers.' . $badge['tier']) }}" @endif>
    <span class="badge__face">
        @if ($badge['masked'])
            <span class="badge__q" aria-hidden="true">?</span>
        @else
            <img src="{{ $badge['icon'] }}" alt="" width="32" height="32" loading="lazy" decoding="async">
        @endif
    </span>
</span>
