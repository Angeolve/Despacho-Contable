@php use App\Support\FiscalEstimateDisplay as Display; @endphp
<x-layouts.client title="Mis resultados">
    @vite('resources/css/fiscal-results.css')
    <div class="client-page-heading"><div><p class="client-eyebrow">Estimaciones preliminares</p><h1>Mis resultados</h1><p>Consulta las estimaciones guardadas y descarga sus documentos cuando lo necesites.</p></div></div>
    <a href="{{ route('fiscal-captures.index') }}" class="client-button client-button-primary">Ir a mis capturas</a>
    <div class="estimate-history">
        @forelse ($estimates as $estimate)
            @php $balance = $estimate->result_snapshot['balance']; @endphp
            <a href="{{ route('fiscal-estimates.show', $estimate->id) }}" class="estimate-history-row">
                <span><strong>Ejercicio {{ $estimate->fiscal_year }}</strong><small>Estimación #{{ $estimate->id }} · {{ $estimate->generated_at->timezone('America/Mexico_City')->format('d/m/Y H:i') }}</small></span>
                <span><strong>{{ $estimate->calculation_status === 'requires_review' ? 'Diferencia parcial' : Display::balanceLabel($balance['scenario_kind']) }}</strong><small>{{ Display::money($balance['scenario_amount']) }} MXN</small></span>
                <x-client.icon name="arrow" />
            </a>
        @empty
            <p class="fiscal-feedback">Todavía no tienes estimaciones. Finaliza una captura para generar la primera.</p>
        @endforelse
    </div>
    {{ $estimates->links() }}
</x-layouts.client>
