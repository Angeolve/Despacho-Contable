@php
    use App\Support\SimplifiedFiscalForm as Form;
    $money = fn ($value) => \App\Support\FiscalEstimateDisplay::money($value ?? '0.00').' MXN';
@endphp
<x-layouts.client title="Calculadora fiscal">
    @vite(['resources/css/fiscal-capture.css', 'resources/js/fiscal-simple.js'])
    <div class="client-page-heading"><div><p class="client-eyebrow">Ejercicio {{ $capture->fiscal_year }} · Sueldos y Salarios</p><h1>Revisa tu captura</h1><p>Los campos dejados vacíos se muestran como $0.00 para estimar; esto no confirma que el concepto no exista fiscalmente.</p></div></div>
    @include('client.fiscal.simple-errors')
    <section class="fiscal-card simple-section" aria-labelledby="review-income-title">
        <h2 id="review-income-title"><x-client.icon name="calculator" />Ingresos del ejercicio</h2>
        @foreach ($capture->employers as $employer)
            <div class="fiscal-review"><h3>Patrón {{ $employer->position }}</h3><dl>
                @foreach (Form::EMPLOYER_FIELDS as $field => $label)<div><dt>{{ $label }}</dt><dd>{{ $money($employer->$field) }}</dd></div>@endforeach
            </dl></div>
        @endforeach
        <p class="fiscal-hint">Los ingresos anuales son brutos e incluyen aguinaldo y prima vacacional. Las prestaciones se muestran como componentes; no se añaden otra vez.</p>
    </section>
    <section class="fiscal-card simple-section" aria-labelledby="review-deduction-title">
        <h2 id="review-deduction-title"><x-client.icon name="results" />Deducciones personales</h2>
        <dl class="simple-review-deductions">@foreach (Form::CATEGORIES as $category => $label)<div><dt>{{ $label }}</dt><dd>{{ $money($data['deductions'][$category] ?? null) }}</dd></div>@endforeach</dl>
    </section>
    @if ($capture->status === \App\Models\FiscalCapture::READY && $estimateAvailable)
        <p class="fiscal-hint simple-entry-note">La captura está lista. La estimación utilizará estos importes y mostrará los supuestos y datos pendientes de revisión.</p>
        @if ($latestEstimate)
            <p class="fiscal-feedback fiscal-feedback-success">Ya existe una estimación de esta captura. Puedes consultarla o generar una nueva si cambiaste y volviste a finalizar los datos.</p>
        @endif
        <div class="fiscal-actions simple-review-actions">
            <a href="{{ route('fiscal-captures.simple.edit', $capture->id) }}" class="client-button fiscal-button-secondary">Corregir captura</a>
            @if ($latestEstimate)<a href="{{ route('fiscal-estimates.show', $latestEstimate->id) }}" class="client-button fiscal-button-secondary">Ver resultado anterior</a>@endif
            <form method="post" action="{{ route('fiscal-captures.estimates.store', $capture->id) }}">
                @csrf
                <button type="submit" class="client-button client-button-primary">Generar estimación preliminar <x-client.icon name="arrow" /></button>
            </form>
        </div>
    @else
        <p class="fiscal-hint simple-entry-note">Finalizar confirma la completitud de esta captura. No valida la procedencia fiscal de los importes ni genera resultados.</p>
        <form class="fiscal-form simple-review-actions" action="{{ route('fiscal-captures.simple.update', $capture->id) }}" method="post">
            @csrf
            <input type="hidden" name="revision" value="{{ $revision }}">
            <input type="hidden" name="review_token" value="{{ $reviewToken }}">
            <div class="fiscal-actions">
                <a href="{{ route('fiscal-captures.simple.edit', $capture->id) }}" class="client-button fiscal-button-secondary">Corregir captura</a>
                <button type="submit" name="intent" value="finalize" class="client-button client-button-primary">Finalizar captura <x-client.icon name="shield" /></button>
            </div>
        </form>
    @endif
    <a href="{{ route('fiscal-captures.index') }}" class="client-text-link">Ver mis borradores <x-client.icon name="arrow" /></a>
</x-layouts.client>

