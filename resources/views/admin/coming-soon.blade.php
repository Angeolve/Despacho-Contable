<x-layouts.admin :title="$title" :icon="$icon">
    <div class="client-page-heading">
        <div><p class="client-eyebrow">Panel administrativo</p><h1>{{ $title }}</h1><p>Esta sección está preparada para su próxima etapa.</p></div>
    </div>
    <section class="client-empty-state" aria-labelledby="admin-upcoming-title">
        <div class="client-empty-symbol" aria-hidden="true"><x-client.icon :name="$icon" /></div>
        <span class="client-status">Próximamente</span>
        <h2 id="admin-upcoming-title">{{ $title }}</h2>
        <p>{{ $description }}</p>
        <div class="client-empty-actions"><a href="{{ route('admin.home') }}" class="client-button client-button-primary">Volver al inicio <x-client.icon name="arrow" /></a></div>
    </section>
</x-layouts.admin>
