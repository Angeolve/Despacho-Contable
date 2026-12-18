@php
    use App\Support\SimplifiedFiscalForm as Form;
    use App\Support\FiscalEstimateDisplay as Display;
    $rows = is_array($data['employers'] ?? null) && array_is_list($data['employers']) && $data['employers'] !== [] ? array_slice($data['employers'], 0, config('fiscal.max_employers') + 1) : [[]];
    $fiscalRules = config('fiscal_years.'.($capture?->fiscal_year ?? config('fiscal.fiscal_year')));
@endphp
<x-layouts.client title="Calculadora fiscal">
    @vite(['resources/css/fiscal-capture.css', 'resources/js/fiscal-simple.js'])
    <header class="fiscal-presentation" aria-labelledby="fiscal-presentation-title">
        <p class="fiscal-presentation-eyebrow"><x-client.icon name="calculator" /><span>W&amp;A BALANCE · ESTIMACIÓN FISCAL PRELIMINAR</span></p>
        <h1 id="fiscal-presentation-title">Conoce tu situación <span>fiscal anual</span></h1>
        <p class="fiscal-presentation-description">Realiza una estimación preliminar de tu ISR anual. Ingresa tus percepciones, retenciones y deducciones personales para conocer de manera aproximada si podrías obtener un saldo a favor o tener un saldo a cargo.</p>
        <p class="fiscal-presentation-context">Diseñado para docentes de secundaria · Ejercicio fiscal {{ config('fiscal.fiscal_year') }}</p>
        <aside class="fiscal-presentation-notice" aria-label="Aviso informativo">
            <p>Los resultados son aproximados y tienen carácter informativo. No constituyen una declaración oficial ni sustituyen la revisión de un contador.</p>
        </aside>
    </header>
    @include('client.fiscal.simple-errors')
    <form class="fiscal-form simple-fiscal-form" data-simple-fiscal-form data-max-employers="{{ config('fiscal.max_employers') }}"
        action="{{ $capture ? route('fiscal-captures.simple.update', $capture->id) : route('fiscal-captures.store') }}" method="post" novalidate>
        @csrf
        @if ($capture)<input type="hidden" name="revision" value="{{ $revision }}">@endif
        <section class="fiscal-card simple-section" aria-labelledby="simple-income-title">
            <h2 id="simple-income-title"><x-client.icon name="calculator" />Ingresos del ejercicio</h2>
            <div data-simple-employers>
                @foreach ($rows as $index => $row)
                    @include('client.fiscal.simple-employer', ['row' => is_array($row) ? $row : []])
                @endforeach
            </div>
            <button type="button" class="simple-add-employer" data-add-employer><span aria-hidden="true">+</span> Agregar otro patrón</button>
            <p class="fiscal-hint" data-employer-count aria-live="polite"></p>
            <template data-employer-template>@include('client.fiscal.simple-employer', ['index' => '__INDEX__', 'row' => []])</template>
        </section>
        <section class="fiscal-card simple-section" aria-labelledby="simple-deductions-title">
            <h2 id="simple-deductions-title"><x-client.icon name="results" />Deducciones personales</h2>
            @if (is_array($fiscalRules))
            <details class="fiscal-limits-guide">
                <summary>Consulta la guía breve de topes fiscales <x-client.icon name="chevron" /></summary>
                <div class="fiscal-limits-guide-body">
                    <p><strong>Límite general:</strong> el menor entre {{ Display::percentage($fiscalRules['general_deduction_basis_points']) }} de los ingresos anuales, incluidos los exentos, y {{ Display::money($fiscalRules['five_uma_annual']) }}. El valor de cinco UMA es provisional y requiere validación del contador.</p>
                    <ul>
                        <li><strong>Gastos funerarios:</strong> hasta una UMA anual ({{ Display::money($fiscalRules['uma_annual']) }}), además del límite general.</li>
                        <li><strong>Aportaciones para el retiro:</strong> hasta {{ Display::percentage($fiscalRules['retirement_basis_points']) }} de ingresos acumulables o cinco UMA anuales, lo menor; se calculan fuera del límite general.</li>
                        <li><strong>Donativos:</strong> hasta {{ Display::percentage($fiscalRules['donation_prior_year_basis_points']) }} de ingresos acumulables del ejercicio anterior; los efectuados al sector público tienen tope de {{ Display::percentage($fiscalRules['public_donation_prior_year_basis_points']) }}, sin exceder {{ Display::percentage($fiscalRules['donation_prior_year_basis_points']) }} en conjunto. También aplica el límite general. Registra solo el importe fiscalmente deducible; el cálculo presupone que cumple esos topes individuales, que no puede comprobar con este formulario.</li>
                        <li><strong>Colegiaturas:</strong> límites anuales por alumno y nivel: preescolar {{ Display::money($fiscalRules['tuition_caps']['preschool']) }}, primaria {{ Display::money($fiscalRules['tuition_caps']['primary']) }}, secundaria {{ Display::money($fiscalRules['tuition_caps']['secondary']) }}, técnico {{ Display::money($fiscalRules['tuition_caps']['technical']) }} y bachillerato {{ Display::money($fiscalRules['tuition_caps']['high_school']) }}. Si un alumno cursó dos niveles en el año, considera el mayor límite. Registra la suma fiscalmente deducible: se considera fuera del límite general, sin verificar alumnos o niveles.</li>
                        <li><strong>Salud, seguro médico, intereses hipotecarios reales y transporte escolar:</strong> pueden aplicar dentro del límite general si cumplen sus requisitos. Los gastos médicos por incapacidad o discapacidad pueden tener una excepción que aquí no se determina.</li>
                    </ul>
                    <p>La procedencia exige comprobantes, beneficiarios y medios de pago fiscalmente válidos. El formulario no verifica esos documentos. La distribución del límite general entre categorías es provisional.</p>
                </div>
            </details>
            @endif
            <div class="fiscal-fields">
                @foreach (Form::CATEGORIES as $category => $label)
                    <x-client.fiscal-money :name="'deductions.'.$category" :label="$label" :value="data_get($data, 'deductions.'.$category)" :errors="$formErrors" :hint="Form::DEDUCTION_HELP[$category]" />
                @endforeach
            </div>
        </section>
        <p class="fiscal-hint simple-entry-note">Puedes escribir 3400, 3,400.50 o pegar $3,400.50. Los campos vacíos se usarán como $0.00 en la estimación; esto no confirma que el concepto no exista fiscalmente. Se requiere ingreso positivo de al menos un patrón.</p>
        <p class="fiscal-hint">Aguinaldo y prima vacacional ya forman parte de los ingresos anuales: no se suman nuevamente. La procedencia fiscal de las deducciones requiere comprobantes y revisión.</p>
        <noscript><p class="fiscal-feedback">Activa JavaScript para agregar o retirar patrones. El guardado y las validaciones se realizan en el servidor.</p></noscript>
        <div class="fiscal-actions">
            <button type="submit" name="intent" value="draft" class="client-button fiscal-button-secondary">Guardar borrador</button>
            <button type="submit" name="intent" value="review" class="client-button client-button-primary">Revisar captura <x-client.icon name="arrow" /></button>
        </div>
    </form>
    <a href="{{ route('fiscal-captures.index') }}" class="client-text-link">Ver mis borradores <x-client.icon name="arrow" /></a>
</x-layouts.client>

