@php
    use App\Support\SimplifiedFiscalForm as Form;
@endphp
<fieldset class="simple-employer" data-simple-employer>
    <legend><x-client.icon name="services" /><span>Sueldos y Salarios · <span data-employer-label>Patrón {{ is_numeric($index) ? $index + 1 : '' }}</span></span></legend>
    <div class="fiscal-fields">
        @foreach (Form::EMPLOYER_FIELDS as $field => $label)
            <x-client.fiscal-money :name="'employers.'.$index.'.'.$field" :label="$label" :value="data_get($row, $field)" :errors="$formErrors"
                :hint="Form::INCOME_HELP[$field]" :data-employer-field="$field" />
        @endforeach
    </div>
    <button type="button" class="fiscal-remove" data-remove-employer>Retirar este patrón</button>
</fieldset>

