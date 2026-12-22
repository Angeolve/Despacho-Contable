@props(['title' => 'Inicio', 'icon' => 'home'])

@php
    $administrator = request()->user();
    $administratorName = trim($administrator->name.' '.$administrator->last_name);
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#390304">
        <meta name="description" content="Panel administrativo de W&A Balance.">
        <title>{{ $title }} · Administración | W&A Balance</title>
        @vite(['resources/css/client.css', 'resources/css/admin.css', 'resources/js/client.js', 'resources/js/admin-catalog.js'])
    </head>
    <body class="client-panel admin-panel">
        <a href="#admin-content" class="client-skip-link">Saltar al contenido</a>
        <div class="client-shell">
            <aside class="client-sidebar" aria-label="Menú principal del administrador">
                <a href="{{ route('admin.home') }}" class="client-brand" aria-label="W&A Balance, inicio del administrador"><x-brand-logo /></a>
                <div class="client-sidebar-rule"></div>
                <p class="client-nav-label">Administración</p>
                <x-admin.navigation />
                <div class="client-sidebar-footer"><x-client.logout /></div>
            </aside>

            <div class="client-workspace">
                <header class="client-header">
                    <div class="client-mobile-bar">
                        <a href="{{ route('admin.home') }}" class="client-mobile-brand" aria-label="W&A Balance, inicio del administrador"><x-brand-logo /></a>
                        <details class="client-mobile-menu" data-client-menu data-menu-label="administrador">
                            <summary aria-label="Abrir menú del administrador" aria-controls="admin-mobile-links" aria-expanded="false">
                                <x-client.icon name="menu" /><span>Menú</span>
                            </summary>
                            <div id="admin-mobile-links" class="client-mobile-links">
                                <x-admin.navigation label="Navegación móvil del administrador" />
                                <div class="client-mobile-logout"><x-client.logout /></div>
                            </div>
                        </details>
                    </div>
                    <div class="client-header-row">
                        <p class="client-section-title"><x-client.icon :name="$icon" /><strong>{{ $title }}</strong></p>
                        <details class="client-account-menu" data-client-account>
                            <summary class="client-account" aria-controls="admin-account-options" aria-expanded="false">
                                <span class="client-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($administrator->name, 0, 1)) }}</span>
                                <span class="client-account-copy"><strong>{{ $administratorName }}</strong><span>Administrador</span></span>
                                <x-client.icon name="chevron" class="client-account-chevron" />
                            </summary>
                            <div id="admin-account-options" class="client-account-options">
                                <a href="{{ route('admin.profile') }}"><x-client.icon name="profile" />Mi perfil</a>
                                <x-client.logout />
                            </div>
                        </details>
                    </div>
                </header>

                <main id="admin-content" class="client-content" tabindex="-1">{{ $slot }}</main>

                <footer class="client-footer">
                    <p>&copy; {{ date('Y') }} W&A Balance <span>Consultoría jurídica, contable y fiscal.</span></p>
                    <a href="{{ route('privacy.notice') }}" target="_blank" rel="noopener noreferrer">Aviso de privacidad <span class="sr-only">(PDF, se abre en otra pestaña)</span><x-client.icon name="external" /></a>
                </footer>
            </div>
        </div>
    </body>
</html>
