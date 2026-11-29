@if (filled($value))
    {{ $value }}
@else
    <span class="ui-tag ui-admin-missing">{{ __('admin.content.missing') }}</span>
@endif
