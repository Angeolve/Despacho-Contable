@php use App\Support\FiscalEstimateDisplay as Display; @endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Estimación fiscal preliminar #{{ $estimate->id }} | W&amp;A Balance</title>
    <style>
        @page { size: letter; margin: 34px 42px 38px; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #233634; font-family: DejaVu Sans, sans-serif; font-size: 9px; line-height: 1.48; }
        h1, h2, p { margin: 0; }
        .header { width: 100%; border-bottom: 2px solid #D5AC58; padding-bottom: 10px; margin-bottom: 10px; }
        .header td { vertical-align: middle; }
        .logo { width: 165px; height: auto; }
        .header-copy { text-align: right; color: #390304; }
        .header-copy strong { display: block; font-size: 15px; }
        .header-copy span { display: block; font-size: 8px; color: #5e6764; }
        .meta { width: 100%; margin-bottom: 9px; }
        .meta td { width: 50%; padding: 2px 6px 2px 0; vertical-align: top; }
        .label { color: #6d7772; font-size: 7.5px; text-transform: uppercase; letter-spacing: .05em; }
        .meta strong { font-size: 9px; }
        .hero { padding: 12px 16px; margin-bottom: 10px; border-left: 4px solid {{ $balance['scenario_kind'] === 'favor' ? '#002E2D' : ($balance['scenario_kind'] === 'cargo' ? '#810F1F' : '#7c827f') }}; background: #F8F5F0; }
        .hero .eyebrow { color: #6d7772; font-size: 8px; text-transform: uppercase; letter-spacing: .07em; }
        .hero h1 { color: #390304; font-size: 15px; margin: 2px 0; }
        .hero .amount { color: {{ $balance['scenario_kind'] === 'favor' ? '#002E2D' : ($balance['scenario_kind'] === 'cargo' ? '#810F1F' : '#5d6763') }}; font-size: 22px; font-weight: 700; }
        .hero .note { margin-top: 4px; color: #596865; font-size: 8px; }
        .section { margin: 0 0 8px; page-break-inside: avoid; }
        .section h2 { padding: 3px 0; border-bottom: 1px solid #D5AC58; color: #390304; font-size: 11px; }
        .facts { width: 100%; border-collapse: collapse; margin-top: 5px; }
        .facts td { padding: 2px 0; border-bottom: 1px solid #e8e1d7; vertical-align: top; }
        .facts td:last-child { text-align: right; white-space: nowrap; font-weight: 600; }
        .facts .total td { padding-top: 5px; color: #002E2D; font-weight: 700; }
        .two { width: 100%; border-collapse: collapse; }
        .two > tbody > tr > td { width: 50%; padding-right: 12px; vertical-align: top; }
        .two > tbody > tr > td:last-child { padding-right: 0; padding-left: 12px; }
        .notice { margin: 6px 0 8px; padding: 6px 9px; background: #F8F5F0; border-left: 2px solid #D5AC58; color: #390304; font-size: 8px; }
        .warnings { padding-left: 14px; margin: 3px 0 0; font-size: 8px; line-height: 1.3; }
        .warnings li { padding-bottom: 1px; }
        .source { font-size: 7.5px; color: #596865; }
        .source a { color: #002E2D; text-decoration: underline; }
        .footer { margin-top: 8px; padding-top: 6px; border-top: 1px solid #D5AC58; color: #5d6763; font-size: 7.5px; }
    </style>
</head>
<body>
    <table class="header"><tr><td><img class="logo" src="{{ $logoData }}" alt="W&amp;A Balance"></td><td class="header-copy"><strong>Estimación fiscal preliminar</strong><span>W&amp;A Balance · Ejercicio {{ $estimate->fiscal_year }}</span></td></tr></table>
    <table class="meta"><tr><td><span class="label">Cliente</span><br><strong>{{ $taxpayerName }}</strong></td><td><span class="label">Identificador y fecha</span><br><strong>#{{ $estimate->id }} · {{ $estimate->generated_at->timezone('America/Mexico_City')->format('d/m/Y H:i') }}</strong><br><span class="label">Importes en pesos mexicanos (MXN)</span></td></tr></table>

    <div class="hero">
        <p class="eyebrow">Resultado de tu estimación preliminar</p>
        <h1>{{ $balanceLabel }}</h1>
        <p class="amount">{{ Display::money($balance['scenario_amount']) }} MXN</p>
        <p class="note">{{ $estimate->calculation_status === 'requires_review' ? 'Escenario calculado que requiere revisión: conceptos pendientes pueden cambiar el importe o el sentido del saldo.' : 'Resultado orientativo sujeto a supuestos y comprobantes.' }}</p>
    </div>

    <table class="two"><tr><td>
        <section class="section"><h2>Ingresos del ejercicio</h2><table class="facts">
            <tr><td>Ingresos anuales brutos</td><td>{{ Display::money($income['gross']) }}</td></tr>
            <tr><td>Aguinaldo exento considerado</td><td>{{ Display::money($income['bonus_exempt_assumed']) }}</td></tr>
            <tr><td>Prima vacacional exenta considerada</td><td>{{ Display::money($income['vacation_exempt_assumed']) }}</td></tr>
            <tr><td>Total exento considerado</td><td>{{ Display::money($totalExempt) }}</td></tr>
            <tr class="total"><td>Ingresos acumulables estimados</td><td>{{ Display::money($income['taxable_scenario']) }}</td></tr>
        </table></section>
    </td><td>
        <section class="section"><h2>Deducciones personales</h2><table class="facts">
            <tr><td>Importes registrados</td><td>{{ Display::money($deductions['registered_total']) }}</td></tr>
            <tr><td>Límite general</td><td>{{ Display::money($deductions['general_limit']) }}</td></tr>
            <tr><td>No considerados por límites</td><td>{{ Display::money($deductions['not_applied_known_limits_total']) }}</td></tr>
            <tr><td>Pendientes de revisión</td><td>{{ Display::money($deductions['pending_review_total']) }}</td></tr>
            <tr class="total"><td>Deducciones consideradas en la estimación</td><td>{{ Display::money($deductions['considered_scenario']) }}</td></tr>
        </table></section>
    </td></tr></table>

    <table class="two"><tr><td>
        <section class="section"><h2>Determinación del ISR anual</h2><table class="facts">
            <tr><td>Base gravable estimada</td><td>{{ Display::money($tax['base']) }}</td></tr>
            <tr><td>Límite inferior aplicado</td><td>{{ Display::money($tax['lower']) }}</td></tr>
            <tr><td>Excedente</td><td>{{ Display::money($tax['excess']) }}</td></tr>
            <tr><td>Porcentaje marginal</td><td>{{ Display::percentage($tax['basis_points']) }}</td></tr>
            <tr><td>Impuesto marginal</td><td>{{ Display::money($tax['marginal_tax']) }}</td></tr>
            <tr><td>Cuota fija</td><td>{{ Display::money($tax['fixed']) }}</td></tr>
            <tr class="total"><td>ISR anual estimado</td><td>{{ Display::money($tax['annual_tax']) }}</td></tr>
        </table></section>
    </td><td>
        <section class="section"><h2>Retenciones y diferencia</h2><table class="facts">
            <tr><td>ISR anual estimado</td><td>{{ Display::money($tax['annual_tax']) }}</td></tr>
            <tr><td>ISR retenido</td><td>{{ Display::money($income['isr_withheld']) }}</td></tr>
            <tr><td>Diferencia firmada</td><td>{{ Display::money($balance['scenario_difference_signed']) }}</td></tr>
            <tr class="total"><td>{{ $balanceLabel }}</td><td>{{ Display::money($balance['scenario_amount']) }}</td></tr>
        </table>
        @if ($balance['effective_rate_percent'] !== null)<p class="source">Tasa efectiva estimada: {{ $balance['effective_rate_percent'] }} % del ingreso acumulable estimado.</p>@endif
        </section>
    </td></tr></table>

    <p class="notice">El aguinaldo y la prima vacacional ya están incluidos en los ingresos brutos. Sus importes exentos son estimados.</p>

    <section class="section"><h2>Tarifa anual utilizada</h2>
        <p class="source">SAT, Anexo 8 de la RMF 2025, tarifa anual para personas físicas. Rango aplicado: {{ $tax['row'] === null ? 'ninguno; base gravable cero' : 'fila '.($tax['row'] + 1).' de 11' }}. <a href="{{ $parameters['source'] }}">Consultar fuente oficial</a>.</p>
    </section>
    <section class="section"><h2>Qué puede cambiar el resultado</h2><ul class="warnings">@foreach ($displayWarnings as $warning)<li>{{ $warning }}</li>@endforeach</ul></section>
    <div class="footer">{{ $generalNotice }} Documento informativo generado desde la instantánea #{{ $estimate->id }}; no constituye una declaración oficial ante el SAT.</div>
</body>
</html>
