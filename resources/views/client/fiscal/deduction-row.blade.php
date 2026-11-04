<div class="fiscal-deduction-row" data-deduction-row data-category="{{ $category }}">
    <input type="hidden" name="deductions[{{ $index }}][category]" value="{{ $category }}" data-row-field="category">
    <div class="fiscal-fields">
        <x-client.fiscal-input :name="'deductions.'.$index.'.amount'" label="Importe anual (MXN)" :value="$row['amount'] ?? null" :errors="$formErrors" inputmode="decimal" placeholder="0.00" data-row-field="amount" />
        @if ($category === 'tuition')
            <x-client.fiscal-input :name="'deductions.'.$index.'.education_level'" label="Nivel educativo" :value="$row['education_level'] ?? null" :errors="$formErrors" maxlength="30" placeholder="Ej. secundaria" data-row-field="education_level" />
            <x-client.fiscal-input :name="'deductions.'.$index.'.beneficiary_reference'" label="Referencia del beneficiario (si hace falta)" :value="$row['beneficiary_reference'] ?? null" :errors="$formErrors" maxlength="80" placeholder="Ej. Beneficiario 1" hint="Usa la misma referencia para la misma persona; no incluyas nombres completos, RFC ni CURP." data-row-field="beneficiary_reference" />
        @endif
    </div>
    <button type="button" class="fiscal-remove" data-remove-deduction>Retirar este registro <span class="sr-only">de {{ $categories[$category] }}</span></button>
</div>
