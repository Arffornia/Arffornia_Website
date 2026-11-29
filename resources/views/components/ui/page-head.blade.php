{{-- Page heading: hazard eyebrow, big title, a lead line, and optional actions in the slot. --}}
@props(['eyebrow', 'title', 'lead' => null])

<header {{ $attributes->merge(['class' => 'ui-pagehead']) }}>
    <x-ui.eyebrow>{{ $eyebrow }}</x-ui.eyebrow>
    <h1 class="ui-h1">{{ $title }}</h1>
    @if ($lead)<p>{{ $lead }}</p>@endif
    {{ $slot }}
</header>
