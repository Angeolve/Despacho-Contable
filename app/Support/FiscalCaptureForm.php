<?php

namespace App\Support;

use App\Models\FiscalCapture;
use App\Services\FiscalCaptureService;
use App\Services\FiscalCaptureValidator;
use Illuminate\Validation\ValidationException;

class FiscalCaptureForm
{
    public const STEPS = [
        1 => 'Información general', 2 => 'Situación laboral', 3 => 'Ingresos',
        4 => 'Retenciones', 5 => 'Deducciones personales', 6 => 'Revisión',
    ];

    public const CATEGORIES = [
        'medical' => 'Gastos médicos, dentales y hospitalarios',
        'medical_insurance' => 'Seguros de gastos médicos',
        'tuition' => 'Colegiaturas',
        'mortgage_interest' => 'Intereses reales hipotecarios',
        'donations' => 'Donativos',
        'retirement' => 'Aportaciones para el retiro',
    ];

    public const INSTITUTIONS = ['public' => 'Pública', 'private' => 'Privada', 'both' => 'Ambas'];

    /** Read-only presentation: reuse the existing rules without changing or saving the capture. */
    public static function completedSteps(?FiscalCapture $capture): array
    {
        if ($capture === null) {
            return [];
        }
        $completed = [];
        for ($step = 1; $step <= 5; $step++) {
            try {
                app(FiscalCaptureValidator::class)->validate(app(FiscalCaptureService::class)->data($capture, $step), $step, true, $capture, true);
                $completed[] = $step;
            } catch (ValidationException) {
                // An incomplete saved section remains pending, even when another step is visited.
            }
        }
        if ($capture->status === FiscalCapture::READY) {
            $completed[] = 6;
        }

        return $completed;
    }

    public static function display(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) ? (string) $value : '';
    }

    public static function errorLabel(string $field): string
    {
        $labels = [
            'institution_type' => 'Tipo de institución', 'employer_count' => 'Número de patrones',
            'scope_confirmed' => 'Confirmación del alcance', 'confirm_reduction' => 'Retirar patrones',
            'worked_full_year' => 'Trabajo durante el año', 'simultaneous_employers' => 'Patrones simultáneos',
            'changed_employment' => 'Cambio de empleo', 'label' => 'Referencia del patrón',
            'taxable_income' => 'Ingresos gravados', 'exempt_income' => 'Ingresos exentos',
            'isr_state' => 'Estado del ISR', 'isr_withheld' => 'ISR retenido',
            'subsidy_state' => 'Estado del subsidio', 'employment_subsidy' => 'Subsidio para el empleo',
            'has_deductions' => 'Deducciones personales', 'selected_categories' => 'Categorías seleccionadas',
            'category' => 'Categoría', 'amount' => 'Importe anual', 'education_level' => 'Nivel educativo',
            'beneficiary_reference' => 'Referencia del beneficiario', 'revision' => 'Cambios de la captura',
            'fiscal_year' => 'Ejercicio fiscal', 'employers' => 'Patrones', 'deductions' => 'Deducciones',
        ];
        $field = preg_replace('/^step_\d+\./', '', $field);
        $parts = explode('.', $field);
        $label = $labels[end($parts)] ?? 'Datos de la captura';
        if (count($parts) > 1 && ctype_digit($parts[1])) {
            $label = ($parts[0] === 'employers' ? 'Patrón ' : 'Registro ').((int) $parts[1] + 1).': '.$label;
        }

        return $label;
    }
}
