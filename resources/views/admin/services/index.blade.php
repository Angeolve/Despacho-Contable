<x-layouts.admin title="Servicios" icon="services">
    <div class="client-page-heading catalog-heading">
        <div><p class="client-eyebrow">Catálogo administrativo</p><h1>Servicios y paquetes</h1><p>Consulta y administra las publicaciones del despacho.</p></div>
        <a class="client-button client-button-primary" href="{{ route('admin.services.create') }}"><x-client.icon name="services" />Crear publicación</a>
    </div>

    @if (session('success')) <div class="catalog-alert catalog-alert-success" role="status">{{ session('success') }}</div> @endif
    @if ($errors->any()) <div class="catalog-alert catalog-alert-error" role="alert">Revisa los filtros e inténtalo de nuevo.</div> @endif

    <form class="catalog-filters" action="{{ route('admin.services') }}" method="get" role="search">
        <label>Buscar por nombre<input type="search" name="q" value="{{ $term }}" placeholder="Nombre del servicio o paquete"></label>
        <label>Publicación<select name="type"><option value="">Todos los tipos</option><option value="individual" @selected(($filters['type'] ?? '') === 'individual')>Servicio individual</option><option value="package" @selected(($filters['type'] ?? '') === 'package')>Paquete</option></select></label>
        <label>Estado<select name="status"><option value="">Todos los estados</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Activo</option><option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactivo</option></select></label>
        <button class="client-button client-button-primary" type="submit">Filtrar</button>
        <a class="catalog-clear" href="{{ route('admin.services') }}">Limpiar</a>
    </form>

    @if ($services->isEmpty())
        <section class="client-empty-state" aria-labelledby="catalog-empty-title">
            <div class="client-empty-symbol" aria-hidden="true"><x-client.icon name="services" /></div>
            <h2 id="catalog-empty-title">{{ request()->hasAny(['q', 'type', 'status']) ? 'No hay coincidencias' : 'El catálogo está vacío' }}</h2>
            <p>{{ request()->hasAny(['q', 'type', 'status']) ? 'Prueba otros términos o filtros.' : 'Crea la primera publicación para comenzar.' }}</p>
        </section>
    @else
        <p class="catalog-count">{{ $services->total() }} {{ $services->total() === 1 ? 'publicación' : 'publicaciones' }}</p>
        <div class="catalog-list">
            @foreach ($services as $service)
                <article class="catalog-item {{ $service->publication_type === 'package' ? 'catalog-item-package' : '' }}">
                    <div class="catalog-item-main">
                        <span class="catalog-type {{ $service->publication_type === 'package' ? 'catalog-type-package' : '' }}">{{ $service->publication_type === 'package' ? 'Paquete' : 'Servicio individual' }}</span>
                        <h2><a href="{{ route('admin.services.show', $service) }}">{{ $service->name }}</a></h2>
                        <p>{{ Str::limit($service->description, 170) }}</p>
                    </div>
                    <div class="catalog-item-facts">
                        <strong>{{ $service->priceLabel() }}</strong>
                        @if ($service->price_provisional) <small>Precio provisional</small> @endif
                        <span>{{ $service->attention_mode === 'automated' ? 'Automatizada' : 'Profesional por WhatsApp' }}</span>
                        <span class="catalog-state {{ $service->is_active ? 'catalog-state-active' : 'catalog-state-inactive' }}">{{ $service->is_active ? 'Activo' : 'Inactivo' }}</span>
                    </div>
                    <div class="catalog-item-actions">
                        <a href="{{ route('admin.services.show', $service) }}"><x-client.icon name="arrow" />Ver detalle</a>
                        <a href="{{ route('admin.services.edit', $service) }}"><x-client.icon name="edit" />Editar</a>
                        <form action="{{ route('admin.services.state', $service) }}" method="post" data-catalog-confirm data-catalog-name="{{ $service->name }}" data-catalog-action="{{ $service->is_active ? 'deactivate' : 'activate' }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="active" value="{{ $service->is_active ? 0 : 1 }}">
                            <button type="submit"><x-client.icon :name="$service->is_active ? 'lock' : 'shield'" />{{ $service->is_active ? 'Desactivar' : 'Activar' }}</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>
        <div class="catalog-pagination">{{ $services->links() }}</div>
    @endif
    <x-admin.catalog-confirm />
</x-layouts.admin>
