<p class="fiscal-intro">Registra únicamente las categorías que correspondan, con punto decimal y sin separadores de miles. Los importes no se consideran automáticamente deducibles; sus requisitos y límites se revisarán antes del cálculo.</p>
<x-client.fiscal-choice name="has_deductions" label="¿Tuviste deducciones personales?" :value="$data['has_deductions'] ?? null" :errors="$formErrors" data-has-deductions />
<div data-deductions-section>
    <p class="fiscal-hint">Selecciona categorías. Puedes agregar varios registros de cada una, hasta {{ config('fiscal.max_deductions') }} en total.</p>
    <div class="fiscal-categories">
        @foreach ($categories as $category => $label)<label class="fiscal-check"><input type="checkbox" name="selected_categories[]" value="{{ $category }}" @checked(in_array($category, $selected, true)) data-category-toggle><span>{{ $label }}</span></label>@endforeach
    </div>
    @php($rowIndex = 0)
    @foreach ($categories as $category => $label)
        <section class="fiscal-category" data-category-section="{{ $category }}"><h3>{{ $label }}</h3><div data-deduction-rows>
            @foreach (is_array($data['deductions'] ?? null) ? $data['deductions'] : [] as $originalIndex => $row)
                @if (is_array($row) && ($row['category'] ?? null) === $category)
                    @include('client.fiscal.deduction-row', ['index' => $originalIndex])
                    @php($rowIndex++)
                @endif
            @endforeach
        </div><button type="button" class="client-button fiscal-button-secondary" data-add-deduction="{{ $category }}">Agregar registro <span class="sr-only">de {{ $label }}</span></button>
        <template data-deduction-template="{{ $category }}">@include('client.fiscal.deduction-row', ['index' => '__INDEX__', 'row' => []])</template></section>
    @endforeach
    <p class="fiscal-hint" data-deduction-count aria-live="polite"></p>
</div>
<noscript><p class="fiscal-feedback">Para seleccionar y agregar registros de deducciones, activa JavaScript. Las validaciones y el guardado se realizan en el servidor.</p></noscript>
