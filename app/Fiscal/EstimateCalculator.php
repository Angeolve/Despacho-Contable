<?php

namespace App\Fiscal;

use App\Support\SimplifiedFiscalForm;
use InvalidArgumentException;

final class EstimateCalculator
{
    public function calculate(array $input, array $parameters): array
    {
        $this->assertParameters($parameters);
        $warnings = [];
        $addWarning = static function (string $code, string $message, ?string $category = null) use (&$warnings): void {
            $warnings[] = array_filter(['code' => $code, 'message' => $message, 'category' => $category], fn ($value) => $value !== null);
        };

        $gross = $withheld = $bonus = $vacation = 0;
        $employers = $input['employers'] ?? null;
        if (! is_array($employers) || ! array_is_list($employers) || count($employers) < 1 || count($employers) > 10) {
            throw new InvalidArgumentException('Expected one to ten employers.');
        }
        foreach ($employers as $employer) {
            if (! is_array($employer)) {
                throw new InvalidArgumentException('Invalid employer.');
            }
            foreach (['annual_gross_income', 'isr_withheld', 'annual_bonus', 'vacation_premium'] as $field) {
                if (! isset($employer[$field]) || ! is_string($employer[$field])) {
                    throw new InvalidArgumentException('Missing employer amount: '.$field);
                }
            }
            $employerGross = Money::cents($employer['annual_gross_income']);
            $employerBonus = Money::cents($employer['annual_bonus']);
            $employerVacation = Money::cents($employer['vacation_premium']);
            if ($employerBonus + $employerVacation > $employerGross) {
                throw new InvalidArgumentException('Benefits exceed annual gross income.');
            }
            $gross += $employerGross;
            $withheld += Money::cents($employer['isr_withheld']);
            $bonus += $employerBonus;
            $vacation += $employerVacation;
        }

        // Provisional calendar assumption: use the UMA effective since February for all benefits.
        $umaDaily = Money::cents($parameters['uma_daily_2025']);
        $bonusExempt = min($bonus, $umaDaily * $parameters['bonus_exempt_uma_days']);
        $vacationExempt = min($vacation, $umaDaily * $parameters['vacation_exempt_uma_days']);
        $taxable = max(0, $gross - $bonusExempt - $vacationExempt);
        if ($bonus > 0 || $vacation > 0) {
            $addWarning('benefit_uma_date_assumed', 'Se usó la UMA vigente desde febrero de 2025 para las prestaciones; no se capturan sus fechas de pago.');
            $addWarning('benefit_eligibility_unverified', 'La exención de aguinaldo y prima vacacional presupone que cumplen los requisitos fiscales; requiere revisar nóminas.');
        }
        $addWarning('other_exempt_income_unknown', 'El formulario no separa otros ingresos exentos o no acumulables de nómina; el ingreso acumulable mostrado es un escenario.');
        $addWarning('employment_subsidy_unknown', 'El subsidio para el empleo no se infiere del ingreso anual y no está incorporado al saldo del escenario.');
        $addWarning('salary_scope_only', 'El escenario considera únicamente los ingresos por sueldos y salarios registrados.');
        $addWarning('five_uma_parameter_provisional', 'Se usan $206,367.60 para cinco UMA anuales de 2025; el contador debe resolver la diferencia con la cifra $206,367.36 de la guía SAT.');

        $categories = $input['deductions'] ?? null;
        if (! is_array($categories) || array_keys($categories) !== array_keys(SimplifiedFiscalForm::CATEGORIES)) {
            throw new InvalidArgumentException('Expected the eight simplified deduction categories in canonical order.');
        }
        $fiveUma = Money::cents($parameters['five_uma_annual']);
        $generalCap = min(Money::percent($gross, $parameters['general_deduction_basis_points']), $fiveUma);
        $generalRemaining = $generalCap;
        $retirementCap = min(Money::percent($taxable, $parameters['retirement_basis_points']), $fiveUma);
        $funeralCap = Money::cents($parameters['uma_annual']) * $parameters['funeral_max_uma_annual'];
        $registeredTotal = $consideredTotal = $pendingTotal = $knownExcludedTotal = $generalConsidered = 0;
        $detail = [];
        $allocationOrder = array_merge($parameters['general_allocation_order'], ['retirement', 'tuition']);
        if (count($allocationOrder) !== count($categories) || count(array_unique($allocationOrder)) !== count($categories)
            || array_diff(array_keys($categories), $allocationOrder) !== []) {
            throw new InvalidArgumentException('Invalid deduction allocation order.');
        }
        foreach ($allocationOrder as $category) {
            $value = $categories[$category];
            if (! is_string($value)) {
                throw new InvalidArgumentException('Missing deduction amount: '.$category);
            }
            $registered = Money::cents($value);
            $considered = $pending = $knownExcluded = 0;
            if ($category === 'tuition') {
                $considered = $registered;
                if ($registered > 0) {
                    $addWarning('tuition_deductible_amount_assumed', 'Se consideró el importe declarado como colegiaturas fiscalmente deducibles, fuera del límite general; no se verificaron alumnos, niveles ni topes individuales.', $category);
                }
            } elseif ($category === 'retirement') {
                $considered = min($registered, $retirementCap);
                $knownExcluded = $registered - $considered;
            } else {
                if ($category === 'donations' && $registered > 0) {
                    $addWarning('donations_individual_limits_assumed', 'Se consideró que el importe declarado de donativos cumple los límites del ejercicio anterior y del tipo de donatario; no se verificaron.', $category);
                }
                $individual = $category === 'funeral' ? min($registered, $funeralCap) : $registered;
                $considered = min($individual, $generalRemaining);
                $generalRemaining -= $considered;
                $generalConsidered += $considered;
                $knownExcluded = $registered - $considered;
                if ($individual > $considered && ! in_array('general_limit_allocation_provisional', array_column($warnings, 'code'), true)) {
                    $addWarning('general_limit_allocation_provisional', 'El límite general se distribuyó en un orden técnico provisional entre categorías.');
                }
            }
            if ($registered > 0 && $pending === 0) {
                $addWarning('deduction_eligibility_unverified', 'El importe considerado presupone CFDI, beneficiario y pago fiscalmente válidos; no se verificaron.', $category);
            }
            if ($category === 'medical' && $registered > 0) {
                $addWarning('medical_disability_exception_unknown', 'El campo médico no distingue gastos por incapacidad o discapacidad exentos del límite general.', $category);
            }
            $detail[$category] = [
                'registered' => Money::decimal($registered), 'considered' => Money::decimal($considered),
                'pending_review' => Money::decimal($pending), 'not_applied_known_limits' => Money::decimal($knownExcluded),
            ];
            $registeredTotal += $registered;
            $consideredTotal += $considered;
            $pendingTotal += $pending;
            $knownExcludedTotal += $knownExcluded;
        }
        $detail = array_replace(array_fill_keys(array_keys(SimplifiedFiscalForm::CATEGORIES), []), $detail);

        $base = max(0, $taxable - $consideredTotal);
        $tax = AnnualTariff::calculate($base, $parameters['annual_tariff']);
        $taxWithoutDeductions = AnnualTariff::calculate($taxable, $parameters['annual_tariff']);
        $difference = Money::cents($tax['annual_tax']) - $withheld;
        $differenceWithoutDeductions = Money::cents($taxWithoutDeductions['annual_tax']) - $withheld;
        $kind = $difference < 0 ? 'favor' : ($difference > 0 ? 'cargo' : 'sin_diferencia');
        $subsidy = $parameters['subsidy'];
        $subsidyUpper = Money::percent(Money::cents($parameters['uma_monthly_january']), $subsidy['january_basis_points'])
            + 11 * Money::percent(Money::cents($parameters['uma_monthly_2025']), $subsidy['february_december_basis_points']);
        $sign = static fn (int $amount): int => $amount <=> 0;
        $needsReview = $pendingTotal > 0 || $difference === 0 || abs($difference) <= $subsidyUpper
            || $sign($difference) !== $sign($differenceWithoutDeductions);
        if ($needsReview) {
            $addWarning('balance_sensitive_to_unknowns', 'Los datos pendientes o la sensibilidad del saldo requieren revisión profesional antes de interpretar su signo.');
        }
        $effectiveRate = $taxable > 0
            ? Money::decimal(intdiv(Money::cents($tax['annual_tax']) * 10000 + intdiv($taxable, 2), $taxable))
            : null;

        return [
            'income' => [
                'gross' => Money::decimal($gross), 'bonus_in_gross' => Money::decimal($bonus),
                'vacation_premium_in_gross' => Money::decimal($vacation),
                'bonus_exempt_assumed' => Money::decimal($bonusExempt),
                'vacation_exempt_assumed' => Money::decimal($vacationExempt),
                'taxable_scenario' => Money::decimal($taxable), 'isr_withheld' => Money::decimal($withheld),
            ],
            'deductions' => [
                'categories' => $detail, 'registered_total' => Money::decimal($registeredTotal),
                'considered_scenario' => Money::decimal($consideredTotal),
                'pending_review_total' => Money::decimal($pendingTotal),
                'not_applied_known_limits_total' => Money::decimal($knownExcludedTotal),
                'general_limit' => Money::decimal($generalCap),
                'general_considered' => Money::decimal($generalConsidered),
                'retirement_limit' => Money::decimal($retirementCap),
                'funeral_limit' => Money::decimal($funeralCap),
            ],
            'tax' => ['base' => Money::decimal($base), ...$tax],
            'balance' => [
                'scenario_difference_signed' => Money::decimal($difference),
                'scenario_amount' => Money::decimal(abs($difference)),
                'scenario_kind' => $kind,
                'calculation_status' => $needsReview ? 'requires_review' : 'conditional',
                'unknown_accreditations' => null,
                'effective_rate_percent' => $effectiveRate,
                'effective_rate_denominator' => 'taxable_scenario',
            ],
            'warnings' => $warnings,
        ];
    }

    private function assertParameters(array $parameters): void
    {
        if (count($parameters['annual_tariff'] ?? []) !== 11 || ! isset($parameters['version'])) {
            throw new InvalidArgumentException('Unsupported fiscal parameter set.');
        }
    }
}
