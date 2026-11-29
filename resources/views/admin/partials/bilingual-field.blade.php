{{-- One text in both languages, English left and French right. Params: $name, $label, $model, $multiline. --}}
<fieldset class="ac-bilingual">
    <legend>{{ $label }}</legend>
    @foreach (['en' => $name, 'fr' => $name . '_fr'] as $locale => $field)
        <div class="ac-bilingual__side" lang="{{ $locale }}">
            <label for="{{ $field }}">{{ __('admin.content.locale_' . $locale) }}</label>
            @if ($multiline ?? false)
                <textarea id="{{ $field }}" name="{{ $field }}" rows="10">{{ old($field, $model->getAttribute($field)) }}</textarea>
            @else
                <input type="text" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $model->getAttribute($field)) }}">
            @endif
            @error($field)
                <p class="ac-error">{{ $message }}</p>
            @enderror
        </div>
    @endforeach
</fieldset>
