{{-- Shared body of the error pages: $key (lang/errors.php group), $icon (App\View\PixelIcons), $wiki (bool). --}}
@php($status = isset($exception) ? $exception->getStatusCode() : 500)
<div class="ui-wrap ui-page err">
    <x-ui.panel lines class="err__card">
        <div class="err__mark" aria-hidden="true">
            <x-ui.hex as="span" class="err__icon ui-scene"><x-ui.px-icon :name="$icon" /></x-ui.hex>
            <span class="err__code">{{ $status }}</span>
        </div>
        <x-ui.eyebrow>{{ __('errors.eyebrow', ['code' => $status]) }}</x-ui.eyebrow>
        <h1 class="ui-h1 err__title">{{ __("errors.$key.title") }}</h1>
        <p class="err__text">{{ __("errors.$key.text") }}</p>
        <div class="err__actions">
            <x-ui.button :href="url('/')">{{ __('errors.home') }}</x-ui.button>
            @if ($wiki ?? false)
                <x-ui.button :href="url('/wiki')" variant="ghost">{{ __('errors.wiki') }}</x-ui.button>
            @endif
        </div>
    </x-ui.panel>
</div>
