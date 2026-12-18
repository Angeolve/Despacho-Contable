<?php

namespace Tests\Unit;

use App\Fiscal\AnnualTariff;
use App\Fiscal\EstimateCalculator;
use App\Fiscal\Money;
use App\Support\SimplifiedFiscalForm;
use App\Support\FiscalMoneyInput;
use PHPUnit\Framework\TestCase;

class FiscalManualCasesTest extends TestCase
{
    private function parameters(): array
    {
        return (require __DIR__.'/../../config/fiscal_years.php')[2025];
    }

    private function employer(string $gross, string $withheld, string $bonus, string $vacation): array
    {
        return ['annual_gross_income' => $gross, 'isr_withheld' => $withheld,
            'annual_bonus' => $bonus, 'vacation_premium' => $vacation];
    }

    private function deductions(array $amounts = []): array
    {
        return array_replace(array_fill_keys(array_keys(SimplifiedFiscalForm::CATEGORIES), '0.00'), $amounts);
    }

    public function test_equivalent_written_amounts_produce_the_same_fiscal_result(): void
    {
        $results = [];
        foreach (['3400', '3,400', '3,400.00'] as $written) {
            $gross = FiscalMoneyInput::normalize($written);
            $results[] = (new EstimateCalculator)->calculate([
                'employers' => [$this->employer($gross, '0.00', '0.00', '0.00')],
                'deductions' => $this->deductions(),
            ], $this->parameters());
        }
        $this->assertSame($results[0], $results[1]);
        $this->assertSame($results[1], $results[2]);
    }

    public function test_case_one_is_an_arithmetic_check_only_and_does_not_claim_2024_tariff_support(): void
    {
        $result = (new EstimateCalculator)->calculate([
            'employers' => [
                $this->employer('311821.00', '45545.00', '3257.00', '1629.00'),
                $this->employer('33796.00', '2196.00', '0.00', '0.00'),
            ], 'deductions' => $this->deductions(),
        ], $this->parameters());
        $this->assertSame('345617.00', $result['income']['gross']);
        $this->assertSame('4886.00', Money::decimal(Money::cents($result['income']['bonus_exempt_assumed']) + Money::cents($result['income']['vacation_exempt_assumed'])));
        $this->assertSame('340731.00', $result['income']['taxable_scenario']);
        $this->assertSame('340731.00', $result['tax']['base']);
        $this->assertSame('52764.16', $result['tax']['annual_tax']);
        $this->assertSame('47741.00', $result['income']['isr_withheld']);
        $this->assertSame('5023.16', $result['balance']['scenario_amount']);
        $this->assertSame('cargo', $result['balance']['scenario_kind']);
    }

    public function test_case_two_new_engine_and_independent_official_base_check(): void
    {
        $parameters = $this->parameters();
        $result = (new EstimateCalculator)->calculate([
            'employers' => [$this->employer('510619.00', '82260.00', '3394.00', '1697.00')],
            'deductions' => $this->deductions(['medical' => '17963.00', 'medical_insurance' => '28776.00', 'tuition' => '32800.00']),
        ], $parameters);
        $this->assertSame('505528.00', $result['income']['taxable_scenario']);
        $this->assertSame('79539.00', $result['deductions']['considered_scenario']);
        $this->assertSame('32800.00', $result['deductions']['categories']['tuition']['considered']);
        $this->assertSame('0.00', $result['deductions']['pending_review_total']);
        $this->assertSame('425989.00', $result['tax']['base']);
        $this->assertSame('72080.14', $result['tax']['annual_tax']);
        $this->assertSame('10179.86', $result['balance']['scenario_amount']);
        $this->assertSame('favor', $result['balance']['scenario_kind']);

        // Official taxable income is supplied solely to the independent tariff check.
        $officialBase = Money::cents('457155.00') - Money::cents('79539.00');
        $this->assertSame('377616.00', Money::decimal($officialBase));
        $officialTaxCheck = AnnualTariff::calculate($officialBase, $parameters['annual_tariff']);
        $this->assertSame('60702.81', $officialTaxCheck['annual_tax']);
        $this->assertSame('21557.19', Money::decimal(Money::cents('82260.00') - Money::cents($officialTaxCheck['annual_tax'])));
    }
}
