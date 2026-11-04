@props(['name', 'label', 'value' => null, 'errors', 'type' => 'text', 'hint' => null])
@php($fieldId = 'fiscal-'.str_replace(['.', '_'], '-', $name))
<div class="fiscal-field">
    <label for="{{ $fieldId }}">{{ $label }}</label>
    <input id="{{ $fieldId }}" name="{{ preg_replace('/\.([^\.]+)/', '[$1]', $name) }}" type="{{ $type }}"
        value="{{ \App\Support\FiscalCaptureForm::display($value) }}" autocomplete="off"
        @if ($errors->has($name)) aria-invalid="true" @endif
        @if ($hint || $errors->has($name)) aria-describedby="{{ $fieldId }}-help" @endif
        {{ $attributes }}>
    @if ($hint || $errors->has($name))
        <p id="{{ $fieldId }}-help" class="{{ $errors->has($name) ? 'fiscal-error' : 'fiscal-hint' }}">{{ $errors->first($name) ?: $hint }}</p>
    @endif
</div>
