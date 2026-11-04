<?php

namespace App\Services;

use App\Models\FiscalCapture;
use App\Models\FiscalDeduction;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class FiscalCaptureValidator
{
    public function validate(array $data, int $step, bool $required, ?FiscalCapture $capture, bool $finalizing = false): array
    {
        array_walk_recursive($data, function (&$value): void {
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($value === '') {
                $value = null;
            }
        });
        $presence = $required ? 'required' : 'nullable';
        $money = ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D'];
        $requiredMoney = $required ? ['required', $money[1]] : $money;
        $rules = [];
        foreach (['id', 'user_id', 'fiscal_year', 'status', 'capture_id', 'fiscal_capture_id', 'rfc', 'curp', 'efirma', 'documents', 'sat_password'] as $field) {
            $rules[$field] = ['missing'];
        }
        if ($step === 1) {
            $rules += [
                'institution_type' => [$presence, Rule::in(['public', 'private', 'both'])],
                'employer_count' => [$presence, 'integer', 'min:1', 'max:'.config('fiscal.max_employers')],
                'scope_confirmed' => $required ? ['accepted'] : ['nullable', 'boolean'],
                'confirm_reduction' => ['nullable', 'boolean'],
            ];
        } elseif ($step === 2) {
            foreach (['worked_full_year', 'simultaneous_employers', 'changed_employment'] as $field) {
                $rules[$field] = [$presence, 'boolean'];
            }
        } elseif ($step === 3 || $step === 4) {
            $rules['employers'] = [$presence, 'array', 'list', 'max:'.config('fiscal.max_employers')];
            $fields = $step === 3 ? ['label', 'taxable_income', 'exempt_income'] : ['isr_state', 'isr_withheld', 'subsidy_state', 'employment_subsidy'];
            $rules['employers.*'] = ['array:'.implode(',', $fields)];
            if ($step === 3) {
                $rules += [
                    'employers.*.label' => ['nullable', 'string', 'max:150'],
                    'employers.*.taxable_income' => $requiredMoney,
                    'employers.*.exempt_income' => $requiredMoney,
                ];
            } else {
                $rules += [
                    'employers.*.isr_state' => [$presence, Rule::in($finalizing ? ['known'] : ['known', 'unknown'])],
                    'employers.*.isr_withheld' => $money,
                    'employers.*.subsidy_state' => [$presence, Rule::in($finalizing ? ['known', 'not_applicable'] : ['known', 'unknown', 'not_applicable'])],
                    'employers.*.employment_subsidy' => $money,
                ];
            }
        } elseif ($step === 5) {
            $rules += [
                'has_deductions' => [$presence, 'boolean'],
                'selected_categories' => ['nullable', 'array', 'list', 'max:6'],
                'selected_categories.*' => ['required', 'distinct', Rule::in(FiscalDeduction::CATEGORIES)],
                'deductions' => ['nullable', 'array', 'list', 'max:'.config('fiscal.max_deductions')],
                'deductions.*' => ['array:category,amount,education_level,beneficiary_reference'],
                'deductions.*.category' => ['required', Rule::in(FiscalDeduction::CATEGORIES)],
                'deductions.*.amount' => $requiredMoney,
                'deductions.*.education_level' => ['nullable', 'string', 'max:30'],
                'deductions.*.beneficiary_reference' => ['nullable', 'string', 'max:80'],
            ];
        }
        $validator = Validator::make($data, $rules, [
            'required' => 'Completa este dato para continuar.',
            'accepted' => 'Esta captura es solo para docentes de secundaria con ingresos exclusivamente salariales dentro del alcance. Necesitas atención profesional si tu caso es distinto.',
            'boolean' => 'Selecciona Sí o No.',
            'integer' => 'Introduce un número entero.',
            'regex' => 'Introduce un importe no negativo, con hasta 12 dígitos enteros y máximo dos decimales separados por punto, sin separadores de miles.',
            'in' => 'Selecciona una opción válida. Los importes desconocidos deben aclararse antes de finalizar.',
            'max' => 'Se excedió el límite permitido para este dato.',
            'min' => 'El número de patrones debe ser al menos uno.',
            'array' => 'La estructura de los datos no es válida.',
            'list' => 'La estructura de la lista no es válida.',
            'missing' => 'Este dato lo establece el servidor y no puede enviarse desde el formulario.',
            'distinct' => 'No repitas una categoría seleccionada.',
            'string' => 'Introduce un texto válido.',
        ]);
        $validator->after(function ($validator) use ($data, $step, $required, $capture): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($step === 1 && isset($data['employer_count']) && $capture) {
                if ((int) $data['employer_count'] < $capture->employers->count() && ! ($data['confirm_reduction'] ?? false)) {
                    $validator->errors()->add('confirm_reduction', 'Confirma que deseas retirar los últimos patrones y sus importes.');
                }
                if ((int) $data['employer_count'] < 2 && $capture->simultaneous_employers) {
                    $validator->errors()->add('employer_count', 'Si hubo patrones simultáneos debes registrar al menos dos.');
                }
            }
            if ($step === 2 && ($data['simultaneous_employers'] ?? false) && $capture?->employer_count !== null && $capture->employer_count < 2) {
                $validator->errors()->add('simultaneous_employers', 'Para indicar patrones simultáneos registra al menos dos patrones.');
            }
            if ($step === 3 || $step === 4) {
                $rows = $data['employers'] ?? [];
                if (count($rows) !== (int) $capture?->employer_count) {
                    $validator->errors()->add('employers', 'La lista debe coincidir con el número de patrones de Información general.');
                }
                if ($step === 4) {
                    foreach ($rows as $index => $row) {
                        foreach (['isr' => 'isr_withheld', 'subsidy' => 'employment_subsidy'] as $state => $amount) {
                            $known = ($row[$state.'_state'] ?? null) === 'known';
                            $provided = isset($row[$amount]) && $row[$amount] !== '';
                            if ($required && $known && ! $provided) {
                                $validator->errors()->add("employers.$index.$amount", 'Introduce el importe conocido; cero es válido.');
                            }
                            if (! $known && $provided) {
                                $validator->errors()->add("employers.$index.$amount", 'No envíes un importe si el dato es desconocido o no aplica.');
                            }
                        }
                    }
                }
            }
            if ($step === 5) {
                $selected = $data['selected_categories'] ?? [];
                $rows = $data['deductions'] ?? [];
                $has = (bool) ($data['has_deductions'] ?? false);
                if (! $has && ($rows !== [] || $selected !== [])) {
                    $validator->errors()->add('has_deductions', 'Selecciona Sí para guardar deducciones, o retira sus registros.');
                }
                if ($required && $has && ($selected === [] || $rows === [])) {
                    $validator->errors()->add('deductions', 'Selecciona al menos una categoría y registra su importe.');
                }
                foreach ($rows as $index => $row) {
                    if (! in_array($row['category'], $selected, true)) {
                        $validator->errors()->add("deductions.$index.category", 'La categoría debe estar seleccionada.');
                    }
                    if ($required && $row['category'] === 'tuition' && empty($row['education_level'])) {
                        $validator->errors()->add("deductions.$index.education_level", 'Indica el nivel educativo de esta colegiatura.');
                    }
                    if ($row['category'] !== 'tuition' && (! empty($row['education_level']) || ! empty($row['beneficiary_reference']))) {
                        $validator->errors()->add("deductions.$index.education_level", 'Estos detalles solo corresponden a colegiaturas.');
                    }
                }
                if ($required && array_diff($selected, array_column($rows, 'category')) !== []) {
                    $validator->errors()->add('deductions', 'Cada categoría seleccionada necesita al menos un registro.');
                }
            }
        });

        return $validator->validate();
    }
}
