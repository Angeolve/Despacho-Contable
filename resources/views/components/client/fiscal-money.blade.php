@props(['name', 'label', 'value' => null, 'errors', 'hint'])
@php($fieldId = 'simple-'.str_replace(['.', '_'], '-', $name))
<div class="fiscal-field">
    <label for="{{ $fieldId }}">{{ $label }}</label>
    <div class="fiscal-money-control">
        <span aria-hidden="true">$</span>
        <input id="{{ $fieldId }}" name="{{ preg_replace('/\.([^\.]+)/', '[$1]', $name) }}" type="text" inputmode="decimal" data-fiscal-money
            value="{{ \App\Support\FiscalCaptureForm::display($value) }}" autocomplete="off"
            aria-describedby="{{ $fieldId }}-help" @if ($errors->has($name)) aria-invalid="true" @endif {{ $attributes }}>
    </div>
    <p id="{{ $fieldId }}-help" class="{{ $errors->has($name) ? 'fiscal-error' : 'fiscal-hint' }}">{{ $errors->first($name) ?: $hint }}</p>
</div>

