@props(['privacy', 'label' => null, 'hint' => null])

{{-- A public/private switch bound by resources/js/privacy-switch.ts: progression visibility (spec 019 Q4) by default, or "appear in rankings". --}}
<div {{ $attributes->merge(['class' => 'privacy-switch']) }}>
    <label class="progression-privacy">
        <input type="checkbox" role="switch" data-privacy-switch data-url="{{ $privacy['url'] }}" data-csrf="{{ csrf_token() }}"
            data-failed="{{ __('progression.privacy_failed') }}" @checked($privacy['public'])>
        <span>{{ $label ?? __('progression.privacy_public') }}</span>
    </label>
    <p class="progression-privacy__hint" data-privacy-hint>{{ $hint ?? __('progression.privacy_hint') }}</p>
</div>
