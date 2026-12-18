<?php

namespace App\Support;

final class FiscalEstimateNotice
{
    public const GENERAL = 'Esta estimación se realiza con base en la información proporcionada y los supuestos fiscales aplicables. El resultado es aproximado y puede variar respecto a la declaración anual oficial. No sustituye la revisión de un contador.';

    public static function specific(array $warnings): array
    {
        $codes = array_column($warnings, 'code');
        $has = static fn (array $candidates): bool => array_intersect($candidates, $codes) !== [];
        $notices = [];
        if ($has(['other_exempt_income_unknown', 'salary_scope_only'])) {
            $notices[] = $has(['benefit_eligibility_unverified', 'benefit_uma_date_assumed'])
                ? 'Otros ingresos exentos y la exención de aguinaldo y prima vacacional requieren revisar las nóminas; pueden cambiar el resultado.'
                : 'Otros ingresos exentos o conceptos de nómina no capturados pueden cambiar el resultado.';
        }
        if ($has(['employment_subsidy_unknown'])) {
            $notices[] = 'El subsidio para el empleo y otros acreditamientos no determinados no se incluyen en el saldo.';
        }
        if ($has(['deduction_eligibility_unverified', 'donations_limit_unknown', 'tuition_limit_unknown', 'donations_individual_limits_assumed', 'tuition_deductible_amount_assumed', 'general_limit_allocation_provisional', 'medical_disability_exception_unknown'])) {
            $notices[] = 'Las deducciones dependen de comprobantes, requisitos y límites que este formulario no verifica por completo.';
        }
        if ($has(['balance_sensitive_to_unknowns'])) {
            $notices[] = 'Hay conceptos pendientes que podrían cambiar el importe o el sentido del saldo; revisa este escenario con un contador.';
        }

        return $notices;
    }
}
