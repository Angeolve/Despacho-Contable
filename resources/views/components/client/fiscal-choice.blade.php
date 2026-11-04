@props(['name', 'label', 'value' => null, 'errors', 'options' => ['1' => 'Sí', '0' => 'No']])
@php($fieldId = 'fiscal-'.str_replace(['.', '_'], '-', $name))
<fieldset class="fiscal-field fiscal-choice" @if ($errors->has($name)) aria-describedby="{{ $fieldId }}-error" @endif {{ $attributes }}>
    <legend>{{ $label }}</legend>
    <div>
        @foreach ($options as $option => $text)
            <label><input type="radio" name="{{ preg_replace('/\.([^\.]+)/', '[$1]', $name) }}" value="{{ $option }}"
                @checked($value !== null && \App\Support\FiscalCaptureForm::display($value) === (string) $option)>{{ $text }}</label>
        @endforeach
    </div>
    @if ($errors->has($name))<p id="{{ $fieldId }}-error" class="fiscal-error">{{ $errors->first($name) }}</p>@endif
</fieldset>
