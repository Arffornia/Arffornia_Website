@props(['privacy', 'label' => null, 'hint' => null])

{{-- A public/private switch bound by resources/js/privacy-switch.ts: progression visibility (spec 019 Q4) by default, "show online" or "appear in rankings". --}}
<div {{ $attributes->merge(['class' => 'privacy-switch']) }}>
    <label class="progression-privacy">
        <span class="progression-privacy__text">
            <span class="progression-privacy__label">{{ $label ?? __('progression.privacy_public') }}</span>
            <small class="progression-privacy__hint" data-privacy-hint>{{ $hint ?? __('progression.privacy_hint') }}</small>
        </span>
        <input class="ui-switch" type="checkbox" role="switch" data-privacy-switch data-url="{{ $privacy['url'] }}" data-csrf="{{ csrf_token() }}"
            data-failed="{{ __('progression.privacy_failed') }}" @checked($privacy['public'])>
    </label>
</div>
