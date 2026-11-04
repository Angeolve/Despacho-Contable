<p class="fiscal-intro">Usa los importes anuales de tus constancias, con punto decimal y sin separadores de miles. No descontaremos ni calcularemos el subsidio. «No lo sé» conservará el importe pendiente.</p>
@forelse ($capture->employers as $index => $employer)
    <fieldset class="fiscal-employer"><legend>Patrón {{ $employer->position }}@if ($employer->label) · {{ $employer->label }}@endif</legend>
        <div data-fiscal-amount-group>
            <x-client.fiscal-choice :name="'employers.'.$index.'.isr_state'" label="ISR retenido durante el año" :value="data_get($data, 'employers.'.$index.'.isr_state')" :options="['known' => 'Conozco el importe', 'unknown' => 'No lo sé']" :errors="$formErrors" />
            <x-client.fiscal-input :name="'employers.'.$index.'.isr_withheld'" label="ISR retenido anual (MXN)" :value="data_get($data, 'employers.'.$index.'.isr_withheld')" :errors="$formErrors" inputmode="decimal" placeholder="0.00" data-fiscal-amount />
        </div>
        <div data-fiscal-amount-group>
            <x-client.fiscal-choice :name="'employers.'.$index.'.subsidy_state'" label="Subsidio para el empleo" :value="data_get($data, 'employers.'.$index.'.subsidy_state')" :options="['known' => 'Conozco el importe', 'not_applicable' => 'No aplica', 'unknown' => 'No lo sé']" :errors="$formErrors" />
            <x-client.fiscal-input :name="'employers.'.$index.'.employment_subsidy'" label="Subsidio anual (MXN)" :value="data_get($data, 'employers.'.$index.'.employment_subsidy')" :errors="$formErrors" inputmode="decimal" placeholder="0.00" data-fiscal-amount />
        </div>
    </fieldset>
@empty<p class="fiscal-feedback">Primero indica el número de patrones en Información general.</p>@endforelse
