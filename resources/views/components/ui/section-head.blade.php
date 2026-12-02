@props(['eyebrow', 'title', 'id' => null, 'lead' => null, 'moreHref' => null, 'moreLabel' => null])

<div class="ui-sec-h">
    <div>
        <x-ui.eyebrow>{{ $eyebrow }}</x-ui.eyebrow>
        <h2 class="ui-h2" @if ($id) id="{{ $id }}" @endif>{{ $title }}</h2>
        @if ($lead)<p>{{ $lead }}</p>@endif
    </div>
    @if ($moreHref)<a class="ui-more" href="{{ $moreHref }}">{{ $moreLabel }} →</a>@endif
</div>
