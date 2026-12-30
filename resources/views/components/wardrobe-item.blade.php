{{-- A cosmetic the player owns. Without `choosable` (team cosmetics) it has no button; `tagged` says the game does not show it. --}}
@props(['cosmetic', 'player', 'choosable' => true, 'tagged' => false])
@php($noteId = 'note-' . $cosmetic['slot'] . '-' . $cosmetic['id'])

<x-ui.panel as="li" @class(['shop-cosmetic', 'wardrobe-item', 'wardrobe-item--chosen' => $cosmetic['chosen']]) data-owned="{{ $cosmetic['slot'] }}/{{ $cosmetic['id'] }}">
    <x-cosmetic-art :cosmetic="$cosmetic" />
    <div class="shop-cosmetic__body">
        <h3>{{ $cosmetic['name'] }}</h3>
        @if ($cosmetic['slot'] === 'title')
            <p class="shop-cosmetic__chat ui-dark">{{ $player->name }} <b>{{ $cosmetic['name'] }}</b></p>
        @elseif (in_array($cosmetic['id'], ['copper', 'lavender'], true) && $cosmetic['slot'] === 'name_colour')
            <p class="shop-cosmetic__chat ui-dark"><span class="shop-cosmetic__name--{{ $cosmetic['id'] }}">{{ $player->name }}</span></p>
        @endif
        <p class="shop-cosmetic__text">{{ $cosmetic['description'] }}</p>
        @if ($tagged || $cosmetic['refundable'])
            <div class="wardrobe-item__notes" id="{{ $noteId }}">
                @if ($tagged)
                    <span class="ui-tag">{{ __('wardrobe.not_drawn') }}</span>
                @endif
                @if ($cosmetic['refundable'])
                    <p>{{ __('wardrobe.ends_refund', ['hours' => \App\Cosmetics\Wardrobe::UNDO_WINDOW_HOURS]) }}</p>
                @endif
            </div>
        @endif
        @if ($choosable)
            <form class="shop-cosmetic__foot" action="{{ route('wardrobe.update') }}" method="POST">
                @csrf
                @method('PUT')
                <input type="hidden" name="slot" value="{{ $cosmetic['slot'] }}">
                <input type="hidden" name="key" value="{{ $cosmetic['chosen'] ? '' : $cosmetic['key'] }}">
                @if ($cosmetic['chosen'])
                    <span class="wardrobe-item__state">{{ __('wardrobe.chosen') }}</span>
                    <x-ui.button type="submit" variant="ghost" size="sm" :aria-label="__('wardrobe.take_off_item', ['name' => $cosmetic['name']])">{{ __('wardrobe.take_off') }}</x-ui.button>
                @else
                    <x-ui.button type="submit" size="sm" :aria-describedby="$tagged || $cosmetic['refundable'] ? $noteId : null" :aria-label="__('wardrobe.choose_item', ['name' => $cosmetic['name']])">{{ __('wardrobe.choose') }}</x-ui.button>
                @endif
            </form>
        @endif
    </div>
</x-ui.panel>
