@php
    use App\Support\SimplifiedFiscalForm as Form;
    $rows = is_array($data['employers'] ?? null) && array_is_list($data['employers']) && $data['employers'] !== [] ? array_slice($data['employers'], 0, config('fiscal.max_employers') + 1) : [[]];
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
    @if ($capture?->status === 'ready')<p class="fiscal-feedback fiscal-feedback-success">Captura lista. Puedes corregirla; guardar cambios la devuelve a borrador.</p>@endif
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
            <div class="fiscal-fields">
                @foreach (Form::CATEGORIES as $category => $label)
                    <x-client.fiscal-money :name="'deductions.'.$category" :label="$label" :value="data_get($data, 'deductions.'.$category)" :errors="$formErrors" :hint="Form::DEDUCTION_HELP[$category]" />
                @endforeach
            </div>
        </section>
        <p class="fiscal-hint simple-entry-note">Usa punto decimal, sin separadores de miles. Deja pendientes los datos que no conoces y guarda un borrador. Escribe 0 únicamente si confirmas que no hubo importe.</p>
        <p class="fiscal-hint">Aguinaldo y prima vacacional ya forman parte de los ingresos anuales: no se suman nuevamente. Aquí no se calculan impuestos, exenciones ni topes.</p>
        <noscript><p class="fiscal-feedback">Activa JavaScript para agregar o retirar patrones. El guardado y las validaciones se realizan en el servidor.</p></noscript>
        <div class="fiscal-actions">
            <button type="submit" name="intent" value="draft" class="client-button fiscal-button-secondary">Guardar borrador</button>
            <button type="submit" name="intent" value="review" class="client-button client-button-primary">Revisar captura <x-client.icon name="arrow" /></button>
        </div>
    </form>
    <a href="{{ route('fiscal-captures.index') }}" class="client-text-link">Ver mis borradores <x-client.icon name="arrow" /></a>
</x-layouts.client>

