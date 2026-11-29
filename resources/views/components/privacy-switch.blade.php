@props(['privacy'])

{{-- Public/private switch of a progression (spec 019 Q4), bound by resources/js/privacy-switch.ts. --}}
<div {{ $attributes->merge(['class' => 'privacy-switch']) }}>
    <label class="progression-privacy">
        <input type="checkbox" role="switch" data-privacy-switch data-url="{{ $privacy['url'] }}" data-csrf="{{ csrf_token() }}"
            data-failed="{{ __('progression.privacy_failed') }}" @checked($privacy['public'])>
        <span>{{ __('progression.privacy_public') }}</span>
    </label>
    <p class="progression-privacy__hint" data-privacy-hint>{{ __('progression.privacy_hint') }}</p>
</div>
