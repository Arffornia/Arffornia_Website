{{-- One cosmetic, what it does to the balance (`rows`: label => amount), then the note and the buttons of the page. --}}
@props(['cosmetic', 'rows'])

<x-ui.panel as="section" class="shop-confirm" data-cosmetic-confirm>
    <x-cosmetic-art :cosmetic="['slot' => $cosmetic->slot, 'image' => $cosmetic->pictureUrl()]" />
    <div class="shop-confirm__body">
        <h2 class="ui-h3">{{ $cosmetic->localizedName() }}</h2>
        <p class="shop-cosmetic__text">{{ $cosmetic->localizedDescription() }}</p>
        <dl>
            @foreach ($rows as $label => $amount)
                <div><dt>{{ $label }}</dt><dd><x-arffs :value="$amount" /></dd></div>
            @endforeach
        </dl>
        {{ $slot }}
    </div>
</x-ui.panel>
