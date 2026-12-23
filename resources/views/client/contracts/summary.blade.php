<x-layouts.client title="Resumen de contratación">
    @vite(['resources/css/contracts.css', 'resources/js/contracts.js'])
    <div class="client-page-heading contract-heading"><div><p class="client-eyebrow">Antes de confirmar</p><h1>{{ $service->name }}</h1><p>Revisa el precio, las condiciones y la modalidad de atención.</p></div><a class="client-button contract-button-outline" href="{{ url('/') }}#servicios">← Volver al catálogo</a></div>
    @if(session('conditions_changed')) <div class="contract-alert" role="alert">{{ session('conditions_changed') }}</div> @endif
    <div class="contract-grid">
        <section class="contract-card"><p class="client-eyebrow">Publicación seleccionada</p><h2>{{ $snapshot['name'] }}</h2><p>{{ $snapshot['description'] }}</p><dl class="contract-facts"><div><dt>Modalidad</dt><dd>{{ $snapshot['attention_mode'] === 'automated' ? 'Servicio automatizado' : 'Atención profesional por WhatsApp' }}</dd></div><div><dt>Unidad</dt><dd>{{ $service->priceUnitLabel() }}</dd></div>@if($snapshot['duration_days'])<div><dt>Duración propuesta</dt><dd>{{ $snapshot['duration_days'] }} días</dd></div>@endif</dl>
            @if(!empty($snapshot['included_services']))<h3>Servicios incluidos</h3><ul class="contract-included">@foreach($snapshot['included_services'] as $included)<li>{{ is_array($included) ? ($included['label'] ?? '') : $included }}</li>@endforeach</ul>@endif
            @if($snapshot['price_provisional'])<p class="contract-note">El precio base de esta publicación es provisional. Esta contratación conservará el importe y las condiciones que aceptes aquí.</p>@endif
        </section>
        <section class="contract-card contract-total"><p class="client-eyebrow">Importe de esta contratación</p><dl><div><dt>Precio base</dt><dd>${{ number_format((float)$amounts['base_price'], 2) }}</dd></div><div><dt>IVA (16%)</dt><dd>${{ number_format((float)$amounts['vat_amount'], 2) }}</dd></div><div class="contract-grand-total"><dt>Total a pagar</dt><dd>${{ number_format((float)$amounts['total_amount'], 2) }} MXN</dd></div></dl><p>Al confirmar se registrará una contratación individual con estas condiciones. El pago quedará pendiente hasta que adjuntes un comprobante; su revisión será manual.</p>
            @if($gate->isDemo())<p class="contract-demo">Demostración local con datos ficticios. No transfieras dinero. @if($service->code === \App\Models\Service::TAX_CALCULATOR) La calculadora permanece cerrada durante esta etapa. @endif</p>@endif
            <form method="post" action="{{ route('client.contracts.store', $service->code) }}" data-contract-confirm data-confirm-title="Confirmar contratación" data-confirm-description="Se registrará esta contratación con el precio y las condiciones que acabas de revisar.">@csrf<input type="hidden" name="confirmation_token" value="{{ $token }}"><button class="client-button client-button-primary" type="submit">Confirmar contratación</button></form>
        </section>
    </div>
    <x-contracts.confirm />
</x-layouts.client>
