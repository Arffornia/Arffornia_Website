{{-- One layout for every stat: label on top, big number, unit under. --}}
@props(['label', 'value', 'unit' => null, 'icon' => null, 'iso' => null])

<div {{ $attributes->merge(['class' => 'ui-panel ui-tile']) }}>
    <div class="ui-tile__label">@if ($iso)<x-ui.iso-icon :name="$iso" />@elseif ($icon)<x-ui.px-icon :name="$icon" />@endif<span>{{ $label }}</span></div>
    <b class="ui-tile__value">{{ $value }}</b>
    @if ($unit !== null)<span class="ui-tile__unit">{{ $unit }}</span>@endif
</div>
