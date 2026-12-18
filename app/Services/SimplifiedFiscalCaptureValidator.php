<?php

namespace App\Services;

use App\Support\SimplifiedFiscalForm as Form;
use App\Support\FiscalMoneyInput;
use Illuminate\Support\Facades\Validator;

class SimplifiedFiscalCaptureValidator
{
    public function validate(array $data, bool $complete): array
    {
        $data['employers'] ??= [[]];
        $data['deductions'] ??= [];
        if (is_array($data['employers'])) {
            foreach ($data['employers'] as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }
                foreach (array_keys(Form::EMPLOYER_FIELDS) as $field) {
                    $original = $row[$field] ?? null;
                    $data['employers'][$index][$field] = FiscalMoneyInput::normalize($original) ?? $original;
                }
            }
        }
        if (is_array($data['deductions'] ?? null)) {
            foreach (array_keys(Form::CATEGORIES) as $category) {
                $original = $data['deductions'][$category] ?? null;
                $data['deductions'][$category] = FiscalMoneyInput::normalize($original) ?? $original;
            }
        }
        $money = ['required', 'regex:/^\d{1,12}\.\d{2}$/D'];
        $rules = [
            'employers' => ['required', 'array', 'list', 'min:1', 'max:'.config('fiscal.max_employers')],
            'employers.*' => ['array:'.implode(',', array_keys(Form::EMPLOYER_FIELDS))],
            'deductions' => ['required', 'array:'.implode(',', array_keys(Form::CATEGORIES))],
        ];
        foreach (array_keys(Form::EMPLOYER_FIELDS) as $field) {
            $rules['employers.*.'.$field] = $money;
        }
        foreach (array_keys(Form::CATEGORIES) as $category) {
            $rules['deductions.'.$category] = $money;
        }
        foreach (array_diff(array_keys($data), ['employers', 'deductions', '_token', 'intent', 'revision', 'review_token']) as $field) {
            $rules[$field] = ['missing'];
        }
        $validator = Validator::make($data, $rules, [
            'required' => 'Falta un dato necesario del formulario.',
            'regex' => 'Usa pesos no negativos con hasta 12 dígitos enteros, comas de miles correctas y máximo dos decimales. No uses formatos ambiguos.',
            'array' => 'La estructura de los datos no es válida.',
            'list' => 'La lista de patrones no es válida.',
            'min' => 'Conserva al menos un patrón.',
            'max' => 'Puedes registrar hasta '.config('fiscal.max_employers').' patrones.',
            'missing' => 'Este dato no forma parte del formulario o lo establece el servidor.',
        ]);
        $validator->after(function ($validator) use ($data, $complete): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($data['employers'] ?? [] as $index => $row) {
                if (! isset($row['annual_gross_income'])) {
                    continue;
                }
                // Data consistency only: benefits are components of gross income, never additions.
                $benefits = Form::cents((string) ($row['annual_bonus'] ?? '0')) + Form::cents((string) ($row['vacation_premium'] ?? '0'));
                if ($benefits > Form::cents((string) $row['annual_gross_income'])) {
                    $validator->errors()->add("employers.$index.annual_gross_income", 'El aguinaldo y la prima vacacional ya están incluidos en los ingresos anuales; su suma no puede superarlos.');
                }
            }
            if ($complete && array_sum(array_map(fn ($row) => Form::cents($row['annual_gross_income']), $data['employers'])) === 0) {
                $validator->errors()->add('employers', 'Ingresa ingresos anuales positivos de al menos un patrón para generar la estimación.');
            }
        });

        return $validator->validate();
    }
}
