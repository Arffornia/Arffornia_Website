{{-- Hex-ended progress bar; $value is a percentage. --}}
@props(['value', 'label' => null, 'size' => null])

@php($percent = max(0, min(100, (float) $value)))
<div role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($percent) }}" @if ($label) aria-label="{{ $label }}" @endif
    {{ $attributes->merge(['class' => 'ui-bar' . ($size ? ' ui-bar--' . $size : '')]) }}><i style="width: {{ $percent }}%"></i></div>
