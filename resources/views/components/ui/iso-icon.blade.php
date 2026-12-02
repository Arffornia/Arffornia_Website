{{--
    Isometric pixel-art icon rendered from a Blockbench model (Arffornia_Assets tools/icons/iso), 32 CSS px.
    size="lg" shows 48 CSS px from the 96 px render: exactly half on 1x screens, one to one on 2x.
--}}
@props(['name', 'size' => 'md'])

@php($base = asset('images/ui/iso/' . $name))
@if ($size === 'lg')
<img {{ $attributes->merge(['class' => 'ui-iso ui-iso--lg']) }} src="{{ $base }}@3x.png" alt="" width="48" height="48" decoding="async">
@else
<img {{ $attributes->merge(['class' => 'ui-iso']) }} src="{{ $base }}.png" srcset="{{ $base }}.png 1x, {{ $base }}@2x.png 2x, {{ $base }}@3x.png 3x" alt="" width="32" height="32" decoding="async">
@endif
