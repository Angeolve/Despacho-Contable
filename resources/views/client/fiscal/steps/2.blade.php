<p class="fiscal-intro">Responde sobre todo el ejercicio. Cambiar de empleo no significa necesariamente cambiar de pagador.</p>
<x-client.fiscal-choice name="worked_full_year" label="¿Trabajaste durante todo el año?" :value="$data['worked_full_year'] ?? null" :errors="$formErrors" />
<x-client.fiscal-choice name="simultaneous_employers" label="¿Tuviste dos o más patrones simultáneamente?" :value="$data['simultaneous_employers'] ?? null" :errors="$formErrors" />
<x-client.fiscal-choice name="changed_employment" label="¿Cambiaste de empleo durante el año?" :value="$data['changed_employment'] ?? null" :errors="$formErrors" />
