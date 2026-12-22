@props(['label' => 'Navegación del administrador'])

@php
    $items = [
        ['label' => 'Inicio', 'route' => 'admin.home', 'icon' => 'home'],
        ['label' => 'Servicios', 'route' => 'admin.services', 'icon' => 'services'],
        ['label' => 'Contrataciones', 'route' => 'admin.contracts', 'icon' => 'contracts'],
        ['label' => 'Pagos', 'route' => 'admin.payments', 'icon' => 'payments'],
        ['label' => 'Clientes', 'route' => 'admin.customers', 'icon' => 'customers'],
        ['label' => 'Solicitudes de validación', 'route' => 'admin.validation-requests', 'icon' => 'requests'],
        ['label' => 'Mi perfil', 'route' => 'admin.profile', 'icon' => 'profile'],
    ];
@endphp

<nav aria-label="{{ $label }}" class="client-nav">
    @foreach ($items as $item)
        <a href="{{ route($item['route']) }}" @if (request()->routeIs($item['route'], $item['route'].'.*')) aria-current="page" @endif>
            <x-client.icon :name="$item['icon']" />
            <span>{{ $item['label'] }}</span>
        </a>
    @endforeach
</nav>
