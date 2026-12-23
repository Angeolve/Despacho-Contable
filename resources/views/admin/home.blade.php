<x-layouts.admin title="Inicio">
    @php($contractsReady = \Illuminate\Support\Facades\Schema::hasTable('service_contracts'))
    <div class="client-page-heading">
        <div>
            <p class="client-eyebrow">Administración · W&A Balance</p>
            <h1>Bienvenido, {{ request()->user()->name }}.</h1>
            <p>Este espacio reúne las áreas de trabajo del despacho.</p>
        </div>
        <span class="client-verified"><x-client.icon name="shield" /> Acceso verificado</span>
    </div>

    <section class="admin-intro" aria-labelledby="admin-intro-title">
        <div>
            <p class="admin-intro-eyebrow">Panel administrativo</p>
            <h2 id="admin-intro-title">Una vista clara de tu trabajo.</h2>
            <p>Accede a las secciones administrativas desde el menú. Los indicadores y las actividades pendientes aparecerán aquí cuando sus datos y procesos estén disponibles.</p>
        </div>
        <x-client.icon name="shield" class="admin-intro-icon" />
    </section>

    <section class="admin-sections" aria-labelledby="admin-sections-title">
        <div class="client-section-heading">
            <div><p class="client-eyebrow">Áreas de gestión</p><h2 id="admin-sections-title">Secciones del panel</h2></div>
            <p>La navegación está lista. Las operaciones se incorporarán en etapas posteriores.</p>
        </div>
        <div class="admin-section-grid">
            @foreach ([
                ['route' => 'admin.services', 'icon' => 'services', 'title' => 'Servicios'],
                ['route' => 'admin.contracts', 'icon' => 'contracts', 'title' => 'Contrataciones'],
                ['route' => 'admin.payments', 'icon' => 'payments', 'title' => 'Pagos'],
                ['route' => 'admin.customers', 'icon' => 'customers', 'title' => 'Clientes'],
                ['route' => 'admin.validation-requests', 'icon' => 'requests', 'title' => 'Solicitudes de validación'],
            ] as $section)
                <article class="admin-section-card">
                    <span class="client-card-icon"><x-client.icon :name="$section['icon']" /></span>
                    <div><h3>{{ $section['title'] }}</h3><span class="client-status">{{ $section['route'] === 'admin.contracts' && $contractsReady || $section['route'] === 'admin.services' ? 'Disponible' : 'Próximamente' }}</span></div>
                    <a href="{{ route($section['route']) }}" class="client-text-link">Ver sección <x-client.icon name="arrow" /></a>
                </article>
            @endforeach
        </div>
    </section>
</x-layouts.admin>
