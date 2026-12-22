@props(['service', 'whatsapp' => null])
<article class="landing-package-card {{ $service->code === 'basic_package' ? 'landing-package-basic' : '' }}">
    <div class="landing-package-heading"><span class="landing-package-icon"><x-landing.icon name="folder" /></span><span>Paquete contable</span></div>
    <h4 class="landing-package-name">{{ $service->name }}</h4>
    <p class="landing-package-description">{{ $service->description }}</p>
    <p class="landing-service-mode">Atención profesional por WhatsApp</p>
    <x-landing.catalog-price :service="$service" />
    @if ($service->included_services)
        <h5>Servicios incluidos</h5>
        <ul class="landing-package-included">
            @foreach ($service->included_services as $item)
                <li><x-landing.icon name="check" /><span>{{ $item['label'] }}@if (!empty($item['cadence'])) · {{ $item['cadence'] }}@endif</span></li>
            @endforeach
        </ul>
    @endif
    <x-landing.catalog-action :service="$service" :whatsapp="$whatsapp" />
</article>
