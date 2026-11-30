{{-- Isometric pixel-art icon rendered from a Blockbench model (Arffornia_Assets tools/icons/iso), 32 CSS px. --}}
@props(['name'])

@php($base = asset('images/ui/iso/' . $name))
<img {{ $attributes->merge(['class' => 'ui-iso']) }} src="{{ $base }}.png" srcset="{{ $base }}.png 1x, {{ $base }}@2x.png 2x, {{ $base }}@3x.png 3x" alt="" width="32" height="32" decoding="async">
