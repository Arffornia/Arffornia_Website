{{--
    Progress bar with its caption: $label says what is measured, $value the reading (defaults to "current / max").
    The fill carries a still hazard texture; resources/js/ui.ts fills it in once when it first scrolls into view.
--}}
@props(['current', 'max', 'label', 'value' => null, 'size' => null])

@php
    $percent = $max > 0 ? max(0, min(100, $current / $max * 100)) : 0;
    $number = fn ($n) => number_format((float) $n, 0, __('common.number.decimal'), __('common.number.thousands'));
    $value ??= $number($current) . ' / ' . $number($max);
@endphp
<div {{ $attributes->merge(['class' => 'ui-meter' . ($size ? ' ui-meter--' . $size : '')]) }}>
    <div class="ui-meter__cap"><span>{{ $label }}</span><b>{{ $value }}</b></div>
    <div class="ui-bar" role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="{{ $max }}" aria-valuenow="{{ min($current, $max) }}" aria-valuetext="{{ $value }}">
        <i style="width: {{ round($percent, 2) }}%"></i>
    </div>
</div>
