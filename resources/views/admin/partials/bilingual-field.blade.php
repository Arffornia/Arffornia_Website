{{-- One text in both languages, English left and French right. Params: $name, $label, $model, $multiline. --}}
<fieldset class="ui-admin-bilingual">
    <legend class="ui-field__label">{{ $label }}</legend>
    @foreach (['en' => $name, 'fr' => $name . '_fr'] as $locale => $field)
        <div class="ui-field" lang="{{ $locale }}">
            <label for="{{ $field }}"><span class="ui-admin-lang">{{ strtoupper($locale) }}</span>{{ __('admin.content.locale_' . $locale) }}</label>
            @if ($multiline ?? false)
                <textarea class="ui-input" id="{{ $field }}" name="{{ $field }}" rows="10" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>{{ old($field, $model->getAttribute($field)) }}</textarea>
            @else
                <input class="ui-input" type="text" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $model->getAttribute($field)) }}" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
            @endif
            @error($field)
                <p class="ui-field__error" id="{{ $field }}-error">{{ $message }}</p>
            @enderror
        </div>
    @endforeach
</fieldset>
