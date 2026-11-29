{{-- Flash messages of the last action, and a summary when the form came back with validation errors. --}}
@foreach (['status', 'message'] as $flashKey)
    @if (session($flashKey))
        <div class="ui-flash" role="status"><p>{{ session($flashKey) }}</p></div>
    @endif
@endforeach
@if (session('error'))
    <div class="ui-flash ui-flash--error" role="alert"><p>{{ session('error') }}</p></div>
@endif
@if ($errors->any())
    <div class="ui-flash ui-flash--error" role="alert" data-form-errors><p>{{ __('admin.content.errors') }}</p></div>
@endif
