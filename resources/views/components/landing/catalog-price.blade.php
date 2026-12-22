@props(['service'])
<div class="landing-price-block">
    <p class="landing-service-price">{{ $service->priceLabel() }}</p>
    @if ($service->price_provisional)
        <p class="landing-price-note">Precio provisional, sujeto a confirmación.</p>
    @endif
    <p class="landing-tax-note">{{ $service->price_type === 'fixed' ? 'Importe final con IVA por determinar.' : 'Condiciones de la cotización por confirmar.' }}</p>
    @if ($service->duration_days)
        <p class="landing-duration">Duración propuesta: {{ $service->duration_days }} días.</p>
    @endif
</div>
