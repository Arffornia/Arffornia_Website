@props(['tag'])

<span {{ $attributes->merge(['class' => 'ui-tag ui-tag--' . $tag]) }}>{{ __('mods.tags.' . $tag) }}</span>
