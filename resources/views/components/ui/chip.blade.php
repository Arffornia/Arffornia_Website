@props(['pressed' => false, 'count' => null])

<button type="button" aria-pressed="{{ $pressed ? 'true' : 'false' }}" {{ $attributes->merge(['class' => 'ui-chip']) }}>{{ $slot }}@if ($count !== null)<i>{{ $count }}</i>@endif</button>
