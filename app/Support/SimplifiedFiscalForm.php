<?php

namespace App\Support;

class SimplifiedFiscalForm
{
    public const EMPLOYER_FIELDS = [
        'annual_gross_income' => 'Ingresos anuales',
        'isr_withheld' => 'ISR retenido',
        'annual_bonus' => 'Aguinaldo',
        'vacation_premium' => 'Prima vacacional',
    ];

    public const CATEGORIES = [
        'medical' => 'Gastos médicos, dentales y hospitalarios',
        'funeral' => 'Gastos funerarios',
        'donations' => 'Donativos',
        'mortgage_interest' => 'Intereses reales de créditos hipotecarios',
        'retirement' => 'Aportaciones complementarias de retiro',
        'medical_insurance' => 'Primas de seguros de gastos médicos',
        'tuition' => 'Colegiaturas',
        'school_transport' => 'Transporte escolar obligatorio',
    ];

    public const INCOME_HELP = [
        'annual_gross_income' => 'Total anual bruto, antes de impuestos y descuentos. Ya incluye aguinaldo y prima vacacional.',
        'isr_withheld' => 'ISR retenido por este patrón durante el ejercicio, según tu acumulado de nómina.',
        'annual_bonus' => 'Aguinaldo bruto recibido en el ejercicio. Ya está incluido en tus ingresos anuales.',
        'vacation_premium' => 'Prima vacacional bruta recibida. Ya está incluida en tus ingresos anuales.',
    ];

    public const DEDUCTION_HELP = [
        'medical' => 'Gastos médicos, dentales y hospitalarios respaldados por tus comprobantes.',
        'funeral' => 'Importe de los servicios funerarios correspondientes al ejercicio.',
        'donations' => 'Importe fiscalmente deducible de donativos a instituciones autorizadas, sujeto a los límites aplicables',
        'mortgage_interest' => 'Intereses reales de tu constancia; no el total de las mensualidades del crédito.',
        'retirement' => 'Aportaciones complementarias de retiro respaldadas por tu constancia.',
        'medical_insurance' => 'Primas pagadas de seguros de gastos médicos.',
        'tuition' => 'Suma de colegiaturas fiscalmente deducibles, respetando los límites por alumno y nivel educativo',
        'school_transport' => 'Importe de transporte escolar obligatorio, separado de colegiaturas.',
    ];

    public static function cents(string $amount): int
    {
        [$integer, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return ((int) $integer * 100) + (int) str_pad($fraction, 2, '0');
    }

    public static function errorLabel(string $field): string
    {
        $parts = explode('.', $field);
        if ($parts[0] === 'employers' && isset($parts[1], $parts[2]) && ctype_digit($parts[1])) {
            return 'Patrón '.((int) $parts[1] + 1).': '.(self::EMPLOYER_FIELDS[$parts[2]] ?? 'Importes');
        }
        if ($parts[0] === 'deductions' && isset($parts[1])) {
            return self::CATEGORIES[$parts[1]] ?? 'Deducciones personales';
        }

        return match ($field) {
            'employers' => 'Patrones', 'deductions' => 'Deducciones personales',
            'revision' => 'Cambios de la captura', 'review_token' => 'Revisión de la captura',
            'fiscal_year' => 'Ejercicio fiscal', default => 'Datos de la captura',
        };
    }
}
