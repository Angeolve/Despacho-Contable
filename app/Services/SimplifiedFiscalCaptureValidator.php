<?php

namespace App\Services;

use App\Support\SimplifiedFiscalForm as Form;
use Illuminate\Support\Facades\Validator;

class SimplifiedFiscalCaptureValidator
{
    public function validate(array $data, bool $complete): array
    {
        array_walk_recursive($data, function (&$value): void {
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($value === '') {
                $value = null;
            }
        });
        $presence = $complete ? 'required' : 'nullable';
        $money = [$presence, 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D'];
        $rules = [
            'employers' => [$presence, 'array', 'list', 'min:1', 'max:'.config('fiscal.max_employers')],
            'employers.*' => ['array:'.implode(',', array_keys(Form::EMPLOYER_FIELDS))],
            'deductions' => [$presence, 'array:'.implode(',', array_keys(Form::CATEGORIES))],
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
            'required' => 'Completa este importe. Escribe 0 solo si confirmas que no hubo importe.',
            'regex' => 'Usa un importe no negativo, con hasta 12 dígitos enteros y dos decimales con punto, sin separadores de miles.',
            'array' => 'La estructura de los datos no es válida.',
            'list' => 'La lista de patrones no es válida.',
            'min' => 'Conserva al menos un patrón.',
            'max' => 'Puedes registrar hasta '.config('fiscal.max_employers').' patrones.',
            'missing' => 'Este dato no forma parte del formulario o lo establece el servidor.',
        ]);
        $validator->after(function ($validator) use ($data): void {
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
        });

        return $validator->validate();
    }
}
