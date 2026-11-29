{{-- Hexagonal button (href or a button) or badge (as="span"). --}}
@props(['href' => null, 'as' => null, 'on' => false, 'size' => null])

@php($classes = 'ui-hex' . ($on ? ' ui-hex--on' : '') . ($size ? ' ui-hex--' . $size : ''))
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@elseif ($as === 'span')
    <span {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</span>
@else
    <button {{ $attributes->merge(['type' => 'button', 'class' => $classes]) }}>{{ $slot }}</button>
@endif
