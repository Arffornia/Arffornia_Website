{{-- Status and short answer of a report, for its author. --}}
@props(['report', 'action'])

<x-ui.panel as="form" class="ui-admin-form ui-report-answer" method="POST" :action="$action">
    @csrf
    @method('PUT')
    <h2 class="ui-h3">{{ __('admin.answer.title') }}</h2>
    <p class="ui-field__hint">{{ __('admin.answer.hint') }}</p>
    <div class="ui-field">
        <label for="status">{{ __('admin.answer.status') }}</label>
        <select class="ui-input" id="status" name="status">
            @foreach (\App\Support\ReportStatus::cases() as $status)
                <option value="{{ $status->value }}" @selected(old('status', $report->status->value) === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
    </div>
    <div class="ui-field">
        <label for="staff_reply">{{ __('admin.answer.reply') }}</label>
        <textarea class="ui-input" id="staff_reply" name="staff_reply" rows="4" maxlength="500" @error('staff_reply') aria-invalid="true" aria-describedby="staff_reply-error" @enderror>{{ old('staff_reply', $report->staff_reply) }}</textarea>
        @error('staff_reply')
            <p class="ui-field__error" id="staff_reply-error">{{ $message }}</p>
        @enderror
    </div>
    <div class="ui-admin-form__actions">
        <x-ui.button type="submit">{{ __('admin.answer.save') }}</x-ui.button>
    </div>
</x-ui.panel>
