{{--
    Compact profile banner for the stats and team tabs: the player in 3D, an eyebrow, the heading (the player, or
    their team) and tags. The slot holds the right-hand side (the stats ring).
--}}
@props(['user', 'eyebrow', 'heading' => null, 'headingStat' => null, 'tags' => []])

<section {{ $attributes->merge(['class' => 'profile-banner profile-banner--compact ui-scene']) }} aria-labelledby="profile-name">
    <div class="profile-banner__player">
        <x-ui.mc-player pose="body" :uuid="$user->uuid" :name="$user->name" />
    </div>
    <div class="profile-banner__over">
        <x-ui.eyebrow>{{ $eyebrow }}</x-ui.eyebrow>
        <h1 class="profile-banner__name" id="profile-name" @if ($headingStat) data-stat="{{ $headingStat }}" @endif>{{ $heading ?? $user->name }}</h1>
        @if ($tags !== [])
            <div class="profile-banner__tags">
                @foreach ($tags as $tag)
                    <span class="ui-tag">{{ $tag }}</span>
                @endforeach
            </div>
        @endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="profile-banner__aside">{{ $slot }}</div>
    @endif
</section>
