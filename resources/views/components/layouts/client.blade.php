@props(['title' => 'Inicio'])

@php
    $client = request()->user();
    $clientName = trim($client->name.' '.$client->last_name);
    $sectionIcon = match (request()->route()->getName()) {
        'client.services', 'client.contracts.summary', 'client.contracts.show', 'client.contracts.receipt' => 'services',
        'client.calculator', 'fiscal-captures.index', 'fiscal-captures.create', 'fiscal-captures.edit', 'fiscal-captures.simple.edit', 'fiscal-captures.simple.review' => 'calculator',
        'client.results', 'fiscal-estimates.show', 'fiscal-estimates.pdf' => 'results',
        'client.profile' => 'profile',
        default => 'home',
    };
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#390304">
        <meta name="description" content="Tu espacio personal en W&A Balance.">
        <title>{{ $title }} · Mi espacio | W&A Balance</title>
        @vite(['resources/css/client.css', 'resources/js/client.js'])
    </head>
    <body class="client-panel">
        <a href="#client-content" class="client-skip-link">Saltar al contenido</a>
        <div class="client-shell">
            <aside class="client-sidebar" aria-label="Menú principal del cliente">
                <a href="{{ route('client.home') }}" class="client-brand" aria-label="W&A Balance, inicio del cliente"><x-brand-logo /></a>
                <div class="client-sidebar-rule"></div>
                <p class="client-nav-label">Mi espacio</p>
                <x-client.navigation />
                <div class="client-sidebar-footer">
                    <x-client.logout />
                </div>
            </aside>

            <div class="client-workspace">
                <header class="client-header">
                    <div class="client-mobile-bar">
                        <a href="{{ route('client.home') }}" class="client-mobile-brand" aria-label="W&A Balance, inicio del cliente"><x-brand-logo /></a>
                        <details class="client-mobile-menu" data-client-menu>
                            <summary aria-label="Abrir menú del cliente" aria-controls="client-mobile-links" aria-expanded="false">
                                <x-client.icon name="menu" /><span>Menú</span>
                            </summary>
                            <div id="client-mobile-links" class="client-mobile-links">
                                <x-client.navigation label="Navegación móvil del cliente" />
                                <div class="client-mobile-logout"><x-client.logout /></div>
                            </div>
                        </details>
                    </div>
                    <div class="client-header-row">
                        <p class="client-section-title"><x-client.icon :name="$sectionIcon" /><strong>{{ $title }}</strong></p>
                        <details class="client-account-menu" data-client-account>
                            <summary class="client-account" aria-controls="client-account-options" aria-expanded="false">
                                <span class="client-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($client->name, 0, 1)) }}</span>
                                <span class="client-account-copy"><strong>{{ $clientName }}</strong><span>Cliente</span></span>
                                <x-client.icon name="chevron" class="client-account-chevron" />
                            </summary>
                            <div id="client-account-options" class="client-account-options">
                                <a href="{{ route('client.profile') }}"><x-client.icon name="profile" />Mi perfil</a>
                                <x-client.logout />
                            </div>
                        </details>
                    </div>
                </header>

                <main id="client-content" class="client-content" tabindex="-1">{{ $slot }}</main>

                <footer class="client-footer">
                    <p>&copy; {{ date('Y') }} W&A Balance <span>Consultoría jurídica, contable y fiscal.</span></p>
                    <a href="{{ route('privacy.notice') }}" target="_blank" rel="noopener noreferrer">Aviso de privacidad <span class="sr-only">(PDF, se abre en otra pestaña)</span><x-client.icon name="external" /></a>
                </footer>
            </div>
        </div>
    </body>
</html>
