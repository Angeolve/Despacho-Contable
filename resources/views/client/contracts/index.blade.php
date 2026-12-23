<x-layouts.client title="Mis servicios">
    @vite('resources/css/contracts.css')
    <div class="client-page-heading contract-heading"><div><p class="client-eyebrow">Contrataciones</p><h1>Mis servicios</h1><p>Consulta tus contrataciones, pagos pendientes y comprobantes enviados.</p></div><a class="client-button contract-button-outline" href="{{ url('/') }}#servicios">← Volver al catálogo</a></div>
    @forelse($contracts as $contract)
        <article class="contract-list-item"><div><span class="contract-status contract-status-{{ $contract->status }}">{{ $contract->statusLabel() }}</span><h2>{{ $contract->service_snapshot['name'] ?? 'Servicio' }}</h2><p>Contratado el {{ $contract->created_at->format('d/m/Y') }} · Referencia {{ $contract->internal_reference }}</p>@if($contract->payment_folio)<p>Folio definitivo: {{ $contract->payment_folio }}</p>@endif</div><div class="contract-list-actions"><strong>${{ number_format((float)$contract->total_amount, 2) }} MXN</strong><a class="client-button client-button-primary" href="{{ route('client.contracts.show', $contract) }}">{{ in_array($contract->status, ['pending_payment', 'payment_rejected'], true) ? 'Ver y adjuntar comprobante' : 'Ver detalle' }}</a></div></article>
    @empty
        <section class="client-empty-state"><h2>Aún no tienes contrataciones</h2><p>Cuando contrates un servicio, aparecerá aquí con su referencia y estado.</p><a class="client-button client-button-primary" href="{{ url('/') }}#servicios">Consultar catálogo</a></section>
    @endforelse
    {{ $contracts->links() }}
</x-layouts.client>
