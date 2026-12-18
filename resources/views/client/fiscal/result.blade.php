@php
    use App\Support\FiscalEstimateDisplay as Display;
    use App\Support\SimplifiedFiscalForm as Form;
    $money = fn (string $value) => Display::money($value).' MXN';
    $needsReview = $estimate->calculation_status === 'requires_review';
    $tone = $balance['scenario_kind'];
@endphp
<x-layouts.client title="Resultado fiscal">
    @vite('resources/css/fiscal-results.css')
    <div class="estimate-page-head">
        <div><p class="client-eyebrow">Ejercicio {{ $estimate->fiscal_year }} · Estimación #{{ $estimate->id }}</p><h1>Tu estimación preliminar</h1><p>Generada el {{ $estimate->generated_at->timezone('America/Mexico_City')->format('d/m/Y \a \l\a\s H:i') }} · Importes en pesos mexicanos.</p></div>
        <a href="{{ route('client.results') }}" class="client-text-link">Volver a mis resultados <x-client.icon name="arrow" /></a>
    </div>

    <section class="estimate-hero estimate-hero-{{ $tone }}" aria-labelledby="estimate-balance-title">
        <div class="estimate-hero-main">
            <p class="estimate-overline">Resultado de tu estimación preliminar</p>
            <h2 id="estimate-balance-title">{{ $balanceLabel }}</h2>
            <p class="estimate-amount">{{ $money($balance['scenario_amount']) }}</p>
            <p class="estimate-hero-note">{{ $needsReview ? 'Este es el escenario calculado y requiere revisión: los conceptos no determinados pueden cambiar el importe o el sentido del saldo.' : 'Importe orientativo sujeto a los supuestos y comprobantes indicados abajo.' }}</p>
        </div>
        @if ($balance['effective_rate_percent'] !== null)
            <div class="estimate-rate"><span>Tasa efectiva estimada</span><strong>{{ $balance['effective_rate_percent'] }} %</strong><small>ISR anual / ingreso acumulable estimado</small></div>
        @endif
    </section>
    <p class="estimate-disclaimer">{{ $generalNotice }}</p>

    <div class="estimate-actions">
        <a class="client-button client-button-primary" href="{{ route('fiscal-estimates.pdf', $estimate->id) }}">Descargar estimación en PDF <x-client.icon name="arrow" /></a>
        <div class="estimate-upcoming"><button type="button" class="client-button fiscal-button-secondary" disabled aria-describedby="estimate-upcoming-label">Solicitar validación del contador</button><span id="estimate-upcoming-label">Próximamente</span></div>
    </div>

    <div class="estimate-sections">
        <section class="estimate-section" aria-labelledby="estimate-income-title">
            <h2 id="estimate-income-title">Ingresos del ejercicio</h2>
            <dl class="estimate-facts">
                <div><dt>Ingresos anuales brutos</dt><dd>{{ $money($income['gross']) }}</dd></div>
                <div><dt>Aguinaldo exento considerado</dt><dd>− {{ $money($income['bonus_exempt_assumed']) }}</dd></div>
                <div><dt>Prima vacacional exenta considerada</dt><dd>− {{ $money($income['vacation_exempt_assumed']) }}</dd></div>
                <div><dt>Total exento considerado</dt><dd>{{ $money($totalExempt) }}</dd></div>
                <div class="estimate-fact-total"><dt>Ingresos acumulables estimados</dt><dd>{{ $money($income['taxable_scenario']) }}</dd></div>
            </dl>
            <p class="estimate-section-note">Aguinaldo y prima vacacional ya forman parte del ingreso bruto. Solo se resta la exención considerada.</p>
        </section>

        <section class="estimate-section" aria-labelledby="estimate-deduction-title">
            <h2 id="estimate-deduction-title">Deducciones personales</h2>
            <dl class="estimate-facts">
                <div><dt>Total registrado</dt><dd>{{ $money($deductions['registered_total']) }}</dd></div>
                <div><dt>Límite general del ejercicio</dt><dd>{{ $money($deductions['general_limit']) }}</dd></div>
                <div><dt>No considerado por límites conocidos</dt><dd>{{ $money($deductions['not_applied_known_limits_total']) }}</dd></div>
                <div><dt>Pendiente de revisión</dt><dd>{{ $money($deductions['pending_review_total']) }}</dd></div>
                <div class="estimate-fact-total"><dt>Deducciones consideradas en la estimación</dt><dd>{{ $money($deductions['considered_scenario']) }}</dd></div>
            </dl>
            <details class="estimate-detail"><summary>Ver importes por categoría</summary><div class="estimate-detail-scroll"><table><thead><tr><th scope="col">Categoría</th><th scope="col">Registrado</th><th scope="col">Considerado</th><th scope="col">Pendiente</th><th scope="col">Por límites</th></tr></thead><tbody>
                @foreach (Form::CATEGORIES as $category => $label)
                    @php $row = $deductions['categories'][$category]; @endphp
                    <tr><th scope="row">{{ $label }}</th><td>{{ Display::money($row['registered']) }}</td><td>{{ Display::money($row['considered']) }}</td><td>{{ Display::money($row['pending_review']) }}</td><td>{{ Display::money($row['not_applied_known_limits']) }}</td></tr>
                @endforeach
            </tbody></table></div></details>
            <p class="estimate-section-note">«Pendiente» indica información insuficiente; no significa que la deducción haya sido rechazada.</p>
        </section>

        <section class="estimate-section" aria-labelledby="estimate-tax-title">
            <h2 id="estimate-tax-title">Determinación del ISR anual</h2>
            <dl class="estimate-facts">
                <div><dt>Base gravable estimada</dt><dd>{{ $money($tax['base']) }}</dd></div>
                <div><dt>Límite inferior del rango</dt><dd>{{ $money($tax['lower']) }}</dd></div>
                <div><dt>Excedente del límite inferior</dt><dd>{{ $money($tax['excess']) }}</dd></div>
                <div><dt>Porcentaje aplicable al excedente</dt><dd>{{ Display::percentage($tax['basis_points']) }}</dd></div>
                <div><dt>Impuesto marginal</dt><dd>{{ $money($tax['marginal_tax']) }}</dd></div>
                <div><dt>Cuota fija</dt><dd>{{ $money($tax['fixed']) }}</dd></div>
                <div class="estimate-fact-total"><dt>ISR anual estimado</dt><dd>{{ $money($tax['annual_tax']) }}</dd></div>
            </dl>
        </section>

        <section class="estimate-section" aria-labelledby="estimate-final-title">
            <h2 id="estimate-final-title">Retenciones y resultado</h2>
            <dl class="estimate-facts">
                <div><dt>ISR anual estimado</dt><dd>{{ $money($tax['annual_tax']) }}</dd></div>
                <div><dt>ISR retenido</dt><dd>− {{ $money($income['isr_withheld']) }}</dd></div>
                <div><dt>Diferencia calculada</dt><dd>{{ $money($balance['scenario_difference_signed']) }}</dd></div>
                <div class="estimate-fact-total"><dt>{{ $balanceLabel }}</dt><dd>{{ $money($balance['scenario_amount']) }}</dd></div>
            </dl>
            <p class="estimate-section-note">El subsidio para el empleo y otros acreditamientos no determinados no se infirieron del ingreso anual.</p>
        </section>
    </div>

    <section class="estimate-section estimate-tariff" aria-labelledby="estimate-tariff-title">
        <div class="estimate-section-head"><div><p class="client-eyebrow">Ejercicio {{ $estimate->fiscal_year }}</p><h2 id="estimate-tariff-title">Tarifa anual del ISR</h2></div><a href="{{ $parameters['source'] }}" target="_blank" rel="noopener noreferrer">Fuente oficial: SAT, Anexo 8</a></div>
        <p class="estimate-section-note">{{ $tax['row'] === null ? 'La base gravable es cero; no se aplica un rango.' : 'La fila resaltada corresponde a la base gravable estimada.' }}</p>
        <div class="estimate-table-scroll" role="region" aria-label="Tabla anual del ISR, desplázate horizontalmente si es necesario" tabindex="0"><table class="estimate-tax-table"><thead><tr><th scope="col">Límite inferior</th><th scope="col">Límite superior</th><th scope="col">Cuota fija</th><th scope="col">% sobre excedente</th></tr></thead><tbody>
            @foreach ($parameters['annual_tariff'] as $row)
                <tr @if ($tax['row'] === $loop->index) class="is-applied" aria-current="true" @endif><td>{{ Display::money($row['lower']) }}</td><td>{{ $row['upper'] === null ? 'En adelante' : Display::money($row['upper']) }}</td><td>{{ Display::money($row['fixed']) }}</td><td>{{ Display::percentage($row['basis_points']) }}</td></tr>
            @endforeach
        </tbody></table></div>
    </section>

    <section class="estimate-section estimate-warnings" aria-labelledby="estimate-warnings-title">
        <h2 id="estimate-warnings-title">Qué puede cambiar el resultado</h2>
        <ul>@foreach ($displayWarnings as $warning)<li>{{ $warning }}</li>@endforeach</ul>
    </section>
</x-layouts.client>
