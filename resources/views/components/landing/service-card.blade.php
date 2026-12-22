@props(['service'])
@php
    $icon = match ($service->code) {
        'fiscal_advice' => 'people',
        'periodic_taxes', 'basic_accounting', 'financial_analysis' => 'chart',
        'sat_procedures' => 'folder',
        'electronic_invoicing', 'annual_return' => 'document',
        'basic_payroll' => 'calculator',
        default => 'document',
    };
@endphp
<article class="landing-service-card">
    <div class="landing-service-icon"><x-landing.icon :name="$icon" /></div>
    <div class="landing-service-body">
        <h4>{{ $service->name }}</h4>
        <p class="landing-service-description">{{ $service->description }}</p>
        <p class="landing-service-mode">{{ $service->attention_mode === 'automated' ? 'Atención automatizada' : 'Atención profesional por WhatsApp' }}</p>
        <x-landing.catalog-price :service="$service" />
        <x-landing.catalog-action :service="$service" />
    </div>
</article>
