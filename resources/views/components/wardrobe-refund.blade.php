{{-- Leads to the confirmation page of a refund. --}}
@props(['cosmetic'])
<x-ui.button :href="route('wardrobe.refund', $cosmetic['key'])" variant="ghost" size="sm" :aria-label="__('wardrobe.refund.item', ['name' => $cosmetic['name']])">{{ __('wardrobe.refund.ask') }}</x-ui.button>
