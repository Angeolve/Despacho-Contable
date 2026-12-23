@props(['service', 'whatsapp' => null])
@if ($service->price_type === 'quote' && $whatsapp)
    @php($message = rawurlencode('Hola, me gustaría solicitar una cotización para '.$service->name.'.'))
    <a class="landing-catalog-action landing-catalog-action-quote" href="https://wa.me/{{ $whatsapp }}?text={{ $message }}" target="_blank" rel="noopener noreferrer" aria-label="Solicitar cotización de {{ $service->name }} por WhatsApp (se abre en otra pestaña)">Solicitar cotización <x-landing.icon name="arrow" /></a>
@elseif ($service->price_type === 'fixed')
    @php($commerce = app(\App\Services\CommerceGate::class))
    @if ($commerce->offers() && (! auth()->check() || $commerce->allows(auth()->user())))
        <div class="landing-action-pending"><a class="landing-catalog-action" href="{{ route('client.contracts.summary', $service->code) }}">Contratar</a><span>{{ $commerce->isDemo() ? 'Demostración local · No realizar pagos reales' : 'Revisa las condiciones antes de confirmar' }}</span></div>
    @else
        <div class="landing-action-pending"><button class="landing-catalog-action" type="button" disabled>Contratar</button><span>Contratación disponible próximamente</span></div>
    @endif
@endif
