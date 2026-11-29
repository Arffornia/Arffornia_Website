{{-- Pixel-art icon from App\View\PixelIcons, drawn crisp at any size. --}}
@props(['name'])

<svg {{ $attributes->merge(['class' => 'ui-px']) }} viewBox="0 0 16 16" shape-rendering="crispEdges" aria-hidden="true" focusable="false">@foreach (\App\View\PixelIcons::ICONS[$name] as [$fill, $path])<path fill="{{ $fill }}" d="{{ $path }}"/>@endforeach</svg>
