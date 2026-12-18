<x-layouts.client title="Calculadora fiscal">
    @vite('resources/css/fiscal-capture.css')
    <div class="client-page-heading"><div><p class="client-eyebrow">Captura manual</p><h1>Tus capturas fiscales</h1><p>Retoma tu información. Guardar una captura no realiza ni consume un cálculo.</p></div></div>
    <a href="{{ route('fiscal-captures.create') }}" class="client-button client-button-primary">Nueva captura</a>
    <div class="fiscal-saved-list">
        @forelse ($captures as $capture)
            <a href="{{ $capture->form_version === 2 ? route($capture->status === 'ready' ? 'fiscal-captures.simple.review' : 'fiscal-captures.simple.edit', $capture->id) : route('fiscal-captures.edit', [$capture->id, 1]) }}"><span>Ejercicio {{ $capture->fiscal_year }}</span><strong>{{ $capture->status === 'ready' ? 'Lista para estimar' : 'Borrador' }}</strong>@if ($capture->form_version !== 2)<span>Captura anterior</span>@endif<span>Actualizada {{ $capture->updated_at->format('d/m/Y H:i') }}</span><x-client.icon name="arrow" /></a>
        @empty
            <p>Aún no tienes capturas guardadas.</p>
        @endforelse
    </div>
    {{ $captures->links() }}
</x-layouts.client>
