<x-layouts.admin title="Servicios" icon="services">
    <div class="client-page-heading catalog-heading">
        <div><p class="client-eyebrow">{{ $service->publication_type === 'package' ? 'Paquete contable' : 'Servicio individual' }}</p><h1>{{ $service->name }}</h1><p>Identificador estable: <code>{{ $service->code }}</code></p></div>
        <div class="catalog-heading-actions">
            <a class="client-button catalog-button-secondary" href="{{ route('admin.services') }}"><x-client.icon name="arrow" class="catalog-icon-back" />Volver al catálogo</a>
            <a class="client-button client-button-primary" href="{{ route('admin.services.edit', $service) }}"><x-client.icon name="edit" />Editar publicación</a>
        </div>
    </div>
    @if (session('success')) <div class="catalog-alert catalog-alert-success" role="status">{{ session('success') }}</div> @endif
    @if ($errors->any()) <div class="catalog-alert catalog-alert-error" role="alert">{{ $errors->first() }}</div> @endif

    <div class="catalog-detail-grid">
        <section class="catalog-panel" aria-labelledby="catalog-description-title">
            <span class="catalog-type {{ $service->publication_type === 'package' ? 'catalog-type-package' : '' }}">{{ $service->publication_type === 'package' ? 'Paquete' : 'Servicio individual' }}</span>
            <h2 id="catalog-description-title">Descripción</h2>
            <p class="catalog-description">{{ $service->description }}</p>
            @if ($service->publication_type === 'package')
                <h3>Servicios incluidos</h3>
                <ul class="catalog-included">
                    @foreach ($service->included_services ?? [] as $item)
                        <li><strong>{{ $item['label'] }}</strong>@if (!empty($item['cadence'])) <span>{{ $item['cadence'] }}</span> @endif</li>
                    @endforeach
                </ul>
            @endif
        </section>
        <aside class="catalog-panel catalog-summary" aria-label="Condiciones de la publicación">
            <h2>Condiciones</h2>
            <dl>
                <div><dt>Precio</dt><dd>{{ $service->priceLabel() }}</dd></div>
                @if ($service->price_provisional) <div><dt>Condición</dt><dd>Precio provisional y editable</dd></div> @endif
                <div><dt>Impuestos</dt><dd>{{ $service->price_type === 'fixed' ? 'Más IVA; importe final por determinar' : 'Condiciones por definir en la cotización' }}</dd></div>
                <div><dt>Atención</dt><dd>{{ $service->attention_mode === 'automated' ? 'Automatizada' : 'Profesional por WhatsApp' }}</dd></div>
                <div><dt>Estado</dt><dd class="catalog-state {{ $service->is_active ? 'catalog-state-active' : 'catalog-state-inactive' }}">{{ $service->is_active ? 'Activo' : 'Inactivo' }}</dd></div>
                @if ($service->duration_days) <div><dt>Duración propuesta</dt><dd>{{ $service->duration_days }} días</dd></div> @endif
                <div><dt>Creado</dt><dd>{{ $service->created_at->format('d/m/Y H:i') }}</dd></div>
                <div><dt>Actualizado</dt><dd>{{ $service->updated_at->format('d/m/Y H:i') }}</dd></div>
            </dl>
            <form action="{{ route('admin.services.state', $service) }}" method="post" data-catalog-confirm data-catalog-name="{{ $service->name }}" data-catalog-action="{{ $service->is_active ? 'deactivate' : 'activate' }}">
                @csrf @method('PATCH')<input type="hidden" name="active" value="{{ $service->is_active ? 0 : 1 }}">
                <button class="client-button" type="submit"><x-client.icon :name="$service->is_active ? 'lock' : 'shield'" />{{ $service->is_active ? 'Desactivar' : 'Activar' }}</button>
            </form>
        </aside>
    </div>
    <x-admin.catalog-confirm />
</x-layouts.admin>
