<?php

namespace App\Http\Requests\Admin;

use App\Fiscal\Money;
use App\Models\Service;
use App\Support\FiscalMoneyInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ServiceCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role?->name === 'administrador' && $this->user()->hasVerifiedEmail();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'publication_type' => ['required', Rule::in([Service::INDIVIDUAL, Service::PACKAGE])],
            'attention_mode' => ['required', Rule::in([Service::AUTOMATED, Service::PROFESSIONAL])],
            'price_type' => ['required', Rule::in([Service::FIXED, Service::QUOTE])],
            'base_price' => ['nullable', 'string', 'max:25'],
            'price_unit' => ['nullable', Rule::in(['service', 'cfdi', 'month'])],
            'duration_days' => ['nullable', 'integer', 'between:1,3650'],
            'included_codes' => ['nullable', 'array', 'max:50'],
            'included_codes.*' => ['string', 'max:60'],
            'labels' => ['nullable', 'array'],
            'labels.*' => ['nullable', 'string', 'max:150'],
            'cadences' => ['nullable', 'array'],
            'cadences.*' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $current = $this->route('service');
            $current = $current ? Service::findOrFail((int) $current) : null;
            $key = Service::nameKey($this->input('name'));
            if (Service::where('name_key', $key)->when($current, fn ($query) => $query->whereKeyNot($current->id))->exists()) {
                $validator->errors()->add('name', 'Ya existe una publicación con este nombre.');
            }

            $code = $current?->code;
            $type = $this->input('publication_type');
            $mode = $this->input('attention_mode');
            $priceType = $this->input('price_type');
            if ($code === Service::TAX_CALCULATOR && ($type !== Service::INDIVIDUAL || $mode !== Service::AUTOMATED || $priceType !== Service::FIXED)) {
                $validator->errors()->add('attention_mode', 'La calculadora debe conservarse como servicio individual automatizado con precio fijo.');
            } elseif ($mode === Service::AUTOMATED) {
                $validator->errors()->add('attention_mode', 'La calculadora fiscal es el único servicio automatizado.');
            }
            if ($code === 'basic_package' && ($type !== Service::PACKAGE || $priceType !== Service::FIXED || $this->input('price_unit') !== 'month')) {
                $validator->errors()->add('price_type', 'El Paquete Básico conserva precio fijo mensual más IVA.');
            }
            if ($code === 'basic_package' && ! $this->filled('duration_days')) {
                $validator->errors()->add('duration_days', 'El Paquete Básico requiere una duración propuesta en días.');
            }
            if ($code === 'intermediate_package' && ($type !== Service::PACKAGE || $priceType !== Service::QUOTE)) {
                $validator->errors()->add('price_type', 'El Paquete Intermedio requiere cotización personalizada.');
            }
            if ($current && $current->publication_type === Service::INDIVIDUAL && $type === Service::PACKAGE
                && Service::where('publication_type', Service::PACKAGE)->get()->contains(
                    fn (Service $package) => in_array($current->code, array_column($package->included_services ?? [], 'code'), true)
                )) {
                $validator->errors()->add('publication_type', 'No puedes convertir en paquete un servicio incluido en otro paquete.');
            }

            $rawPrice = $this->input('base_price');
            $hasPrice = is_string($rawPrice) && trim($rawPrice) !== '';
            $normalized = $hasPrice ? FiscalMoneyInput::normalize($rawPrice) : null;
            if ($priceType === Service::FIXED) {
                if (! $hasPrice || $normalized === null || Money::cents($normalized) <= 0) {
                    $validator->errors()->add('base_price', 'Escribe un precio mayor que cero, en MXN y con máximo dos decimales.');
                }
                if (! $this->filled('price_unit')) {
                    $validator->errors()->add('price_unit', 'Selecciona la unidad del precio.');
                }
            } elseif ($hasPrice || $this->filled('price_unit')) {
                $validator->errors()->add('base_price', 'Una cotización personalizada no debe tener precio ni unidad fija.');
            }

            $included = $this->input('included_codes', []);
            if ($type === Service::PACKAGE) {
                if (! is_array($included) || count($included) === 0 || count($included) !== count(array_unique($included))) {
                    $validator->errors()->add('included_codes', 'Selecciona servicios individuales sin repetirlos.');

                    return;
                }
                $individuals = Service::whereIn('code', $included)->where('publication_type', Service::INDIVIDUAL)->pluck('code')->all();
                if (count($individuals) !== count($included)) {
                    $validator->errors()->add('included_codes', 'El desglose solo puede incluir servicios individuales existentes.');
                }
                foreach ($included as $itemCode) {
                    if (trim((string) data_get($this->input('labels', []), $itemCode, '')) === '') {
                        $validator->errors()->add('labels', 'Escribe el nombre visible de cada servicio incluido.');
                        break;
                    }
                }
            }
        });
    }

    public function catalogData(): array
    {
        $fixed = $this->input('price_type') === Service::FIXED;
        $package = $this->input('publication_type') === Service::PACKAGE;
        $included = [];
        if ($package) {
            foreach ($this->input('included_codes', []) as $code) {
                $included[] = [
                    'code' => $code,
                    'label' => trim($this->input("labels.$code")),
                    'cadence' => trim((string) $this->input("cadences.$code")) ?: null,
                ];
            }
        }

        return [
            'name' => $this->input('name'),
            'name_key' => Service::nameKey($this->input('name')),
            'description' => trim($this->input('description')),
            'publication_type' => $this->input('publication_type'),
            'attention_mode' => $this->input('attention_mode'),
            'price_type' => $this->input('price_type'),
            'base_price' => $fixed ? FiscalMoneyInput::normalize($this->input('base_price')) : null,
            'price_unit' => $fixed ? $this->input('price_unit') : null,
            'tax_display' => $fixed ? 'plus_iva' : 'pending',
            'price_provisional' => $this->input('publication_type') === Service::INDIVIDUAL,
            'included_services' => $package ? $included : null,
            'duration_days' => $this->filled('duration_days') ? (int) $this->input('duration_days') : null,
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre de la publicación.',
            'description.required' => 'Escribe la descripción completa.',
            'duration_days.between' => 'La duración debe estar entre 1 y 3650 días.',
        ];
    }
}
