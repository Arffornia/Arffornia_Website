@props(['href' => null, 'variant' => 'primary', 'size' => null])

@php($classes = 'ui-btn ui-btn--' . $variant . ($size ? ' ui-btn--' . $size : ''))
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button', 'class' => $classes]) }}>{{ $slot }}</button>
@endif
