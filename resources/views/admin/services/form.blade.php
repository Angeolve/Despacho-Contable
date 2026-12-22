@php
    $editing = $service !== null;
    $selected = old('included_codes', array_column($service?->included_services ?? [], 'code'));
    $storedLabels = collect($service?->included_services ?? [])->pluck('label', 'code')->all();
    $storedCadences = collect($service?->included_services ?? [])->pluck('cadence', 'code')->all();
    $type = old('publication_type', $service?->publication_type ?? 'individual');
    $priceType = old('price_type', $service?->price_type ?? 'fixed');
@endphp
<x-layouts.admin title="Servicios" icon="services">
    <div class="client-page-heading catalog-heading">
        <div><p class="client-eyebrow">Catálogo administrativo</p><h1>{{ $editing ? 'Editar publicación' : 'Crear publicación' }}</h1><p>{{ $editing ? 'Actualiza las condiciones vigentes de esta publicación.' : 'Registra un servicio individual o un paquete contable.' }}</p></div>
        <a href="{{ $editing ? route('admin.services.show', $service) : route('admin.services') }}" class="catalog-clear">Cancelar</a>
    </div>

    @if ($errors->any())
        <div class="catalog-alert catalog-alert-error" role="alert" tabindex="-1">
            <strong>Revisa los datos indicados.</strong>
            <ul>@foreach ($errors->all() as $message) <li>{{ $message }}</li> @endforeach</ul>
        </div>
    @endif

    <form class="catalog-editor" action="{{ $editing ? route('admin.services.update', $service) : route('admin.services.store') }}" method="post" data-catalog-form>
        @csrf @if ($editing) @method('PUT') @endif
        <section class="catalog-panel" aria-labelledby="catalog-basic-title">
            <h2 id="catalog-basic-title">Información de la publicación</h2>
            @if ($editing) <p class="catalog-immutable">Identificador estable: <code>{{ $service->code }}</code></p> @endif
            <div class="catalog-form-grid">
                <label class="catalog-field catalog-field-wide"><span>Nombre <span aria-hidden="true">*</span></span>
                    <input name="name" type="text" maxlength="150" required value="{{ old('name', $service?->name) }}" @error('name') aria-invalid="true" @enderror>
                    @error('name') <small class="catalog-error">{{ $message }}</small> @enderror
                </label>
                <label class="catalog-field catalog-field-wide"><span>Descripción <span aria-hidden="true">*</span></span>
                    <textarea name="description" rows="6" maxlength="5000" required @error('description') aria-invalid="true" @enderror>{{ old('description', $service?->description) }}</textarea>
                    @error('description') <small class="catalog-error">{{ $message }}</small> @enderror
                </label>
                <label class="catalog-field">Tipo de publicación
                    <select name="publication_type" data-catalog-type>
                        <option value="individual" @selected($type === 'individual')>Servicio individual</option>
                        <option value="package" @selected($type === 'package')>Paquete contable</option>
                    </select>
                </label>
                <label class="catalog-field">Modalidad de atención
                    <select name="attention_mode">
                        @if ($service?->code === \App\Models\Service::TAX_CALCULATOR)
                            <option value="automated" selected>Automatizada</option>
                        @else
                            <option value="professional" selected>Profesional por WhatsApp</option>
                        @endif
                    </select>
                    <small>La calculadora fiscal es el único servicio automatizado.</small>
                </label>
            </div>
        </section>

        <section class="catalog-panel" aria-labelledby="catalog-price-title">
            <h2 id="catalog-price-title">Precio y duración</h2>
            <div class="catalog-form-grid">
                <label class="catalog-field">Tipo de precio
                    <select name="price_type" data-catalog-price-type>
                        <option value="fixed" @selected($priceType === 'fixed')>Precio fijo</option>
                        <option value="quote" @selected($priceType === 'quote')>Cotización personalizada</option>
                    </select>
                </label>
                <div class="catalog-field catalog-conditional" data-catalog-fixed @if ($priceType !== 'fixed') hidden @endif>
                    <label>Precio base en MXN <span aria-hidden="true">*</span><input name="base_price" type="text" inputmode="decimal" maxlength="25" placeholder="$1,000.00" value="{{ old('base_price', $service?->base_price) }}" @error('base_price') aria-invalid="true" @enderror></label>
                    <small>Hasta dos decimales. Los precios individuales son provisionales.</small>
                    @error('base_price') <small class="catalog-error">{{ $message }}</small> @enderror
                </div>
                <div class="catalog-field catalog-conditional" data-catalog-fixed @if ($priceType !== 'fixed') hidden @endif>
                    <label>Unidad del precio <span aria-hidden="true">*</span>
                        <select name="price_unit">
                            <option value="">Seleccionar</option>
                            <option value="service" @selected(old('price_unit', $service?->price_unit) === 'service')>Por servicio</option>
                            <option value="cfdi" @selected(old('price_unit', $service?->price_unit) === 'cfdi')>Por factura (CFDI)</option>
                            <option value="month" @selected(old('price_unit', $service?->price_unit) === 'month')>Mensual</option>
                        </select>
                    </label>
                    @error('price_unit') <small class="catalog-error">{{ $message }}</small> @enderror
                </div>
                <label class="catalog-field">Duración propuesta (días)
                    <input name="duration_days" type="number" min="1" max="3650" step="1" value="{{ old('duration_days', $service?->duration_days) }}" @error('duration_days') aria-invalid="true" @enderror>
                    <small>Deja vacío si no corresponde. La vigencia de la calculadora se definirá en la contratación.</small>
                    @error('duration_days') <small class="catalog-error">{{ $message }}</small> @enderror
                </label>
            </div>
            @if ($service?->code === 'basic_package') <p class="catalog-note">El Paquete Básico conserva la indicación «más IVA». El importe final se determinará al contratar.</p> @endif
            @if ($service?->code === 'intermediate_package') <p class="catalog-note">El Paquete Intermedio permanece como cotización personalizada, sin precio fijo.</p> @endif
        </section>

        <section class="catalog-panel catalog-conditional" data-catalog-package @if ($type !== 'package') hidden @endif aria-labelledby="catalog-included-title">
            <h2 id="catalog-included-title">Desglose del paquete</h2>
            <p>Selecciona servicios individuales y ajusta el nombre visible o la frecuencia de cada uno. La atención se realizará externamente mediante WhatsApp.</p>
            @error('included_codes') <p class="catalog-error">{{ $message }}</p> @enderror
            @error('labels') <p class="catalog-error">{{ $message }}</p> @enderror
            <div class="catalog-included-editor">
                @forelse ($individuals as $individual)
                    <div class="catalog-included-row">
                        <label class="catalog-check"><input type="checkbox" name="included_codes[]" value="{{ $individual->code }}" @checked(in_array($individual->code, $selected, true))><span>{{ $individual->name }} @if (! $individual->is_active) (inactivo) @endif</span></label>
                        <label>Nombre en el desglose<input type="text" name="labels[{{ $individual->code }}]" maxlength="150" value="{{ old('labels.'.$individual->code, $storedLabels[$individual->code] ?? $individual->name) }}"></label>
                        <label>Frecuencia, si aplica<input type="text" name="cadences[{{ $individual->code }}]" maxlength="60" placeholder="Ej. Bimestral" value="{{ old('cadences.'.$individual->code, $storedCadences[$individual->code] ?? '') }}"></label>
                    </div>
                @empty
                    <p>Primero registra al menos un servicio individual.</p>
                @endforelse
            </div>
        </section>

        <div class="catalog-form-actions"><button class="client-button client-button-primary" type="submit">{{ $editing ? 'Guardar cambios' : 'Crear publicación' }}</button><a href="{{ $editing ? route('admin.services.show', $service) : route('admin.services') }}">Cancelar</a></div>
    </form>
</x-layouts.admin>
