<p class="fiscal-intro">Captura los importes anuales de cada pagador por separado, en pesos mexicanos. Usa punto para los decimales, sin separadores de miles. Si no tienes un dato, déjalo pendiente y guarda un borrador. Cero significa que el importe es conocido.</p>
@forelse ($capture->employers as $index => $employer)
    <fieldset class="fiscal-employer"><legend>Patrón {{ $employer->position }}</legend><div class="fiscal-fields">
        <x-client.fiscal-input :name="'employers.'.$index.'.label'" label="Nombre o referencia (opcional)" :value="data_get($data, 'employers.'.$index.'.label')" :errors="$formErrors" maxlength="150" />
        <x-client.fiscal-input :name="'employers.'.$index.'.taxable_income'" label="Ingresos gravados anuales (MXN)" :value="data_get($data, 'employers.'.$index.'.taxable_income')" :errors="$formErrors" inputmode="decimal" placeholder="0.00" />
        <x-client.fiscal-input :name="'employers.'.$index.'.exempt_income'" label="Ingresos exentos anuales (MXN)" :value="data_get($data, 'employers.'.$index.'.exempt_income')" :errors="$formErrors" inputmode="decimal" placeholder="0.00" />
    </div></fieldset>
@empty<p class="fiscal-feedback">Primero indica el número de patrones en Información general.</p>@endforelse
