<?php

namespace Tests\Unit;

use App\Fiscal\AnnualTariff;
use App\Fiscal\EstimateCalculator;
use App\Fiscal\Money;
use App\Support\SimplifiedFiscalForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FiscalEstimateCalculatorTest extends TestCase
{
    private static function parameters(): array
    {
        return (require __DIR__.'/../../config/fiscal_years.php')[2025];
    }

    private static function input(array $employers, array $deductions = []): array
    {
        return ['employers' => $employers, 'deductions' => array_replace(
            array_fill_keys(array_keys(SimplifiedFiscalForm::CATEGORIES), '0.00'), $deductions
        )];
    }

    private static function employer(string $gross, string $withheld = '0.00', string $bonus = '0.00', string $vacation = '0.00'): array
    {
        return ['annual_gross_income' => $gross, 'isr_withheld' => $withheld,
            'annual_bonus' => $bonus, 'vacation_premium' => $vacation];
    }

    public function test_money_uses_exact_cents_and_half_up_percentage_rounding(): void
    {
        $this->assertSame(100005, Money::cents('1000.05'));
        $this->assertSame('1000.05', Money::decimal(100005));
        $this->assertSame('-0.01', Money::decimal(-1));
        $this->assertSame(1, Money::percent(50, 100)); // 0.5 cent rounds up.
        $this->assertSame(0, Money::percent(49, 100));
        $this->assertSame('999999999999.99', Money::decimal(Money::cents('999999999999.99')));
    }

    public static function annualBrackets(): array
    {
        // Official Annex 8 lower bounds, upper bounds and fixed quotas, independent of the application config.
        return [
            ['0.01', '8952.49', '0.00', 0],
            ['8952.50', '75984.55', '171.88', 1],
            ['75984.56', '133536.07', '4461.94', 2],
            ['133536.08', '155229.80', '10723.55', 3],
            ['155229.81', '185852.57', '14194.54', 4],
            ['185852.58', '374837.88', '19682.13', 5],
            ['374837.89', '590795.99', '60049.40', 6],
            ['590796.00', '1127926.84', '110842.74', 7],
            ['1127926.85', '1503902.46', '271981.99', 8],
            ['1503902.47', '4511707.37', '392294.17', 9],
            ['4511707.38', null, '1414947.85', 10],
        ];
    }

    #[DataProvider('annualBrackets')]
    public function test_each_official_bracket_selects_its_lower_and_upper_cent(string $lower, ?string $upper, string $quota, int $row): void
    {
        $tariff = self::parameters()['annual_tariff'];
        $atLower = AnnualTariff::calculate(Money::cents($lower), $tariff);
        $this->assertSame($row, $atLower['row']);
        $this->assertSame($quota, $atLower['annual_tax']);
        if ($upper !== null) {
            $this->assertSame($row, AnnualTariff::calculate(Money::cents($upper), $tariff)['row']);
            if ($row < 10) {
                $this->assertSame($row + 1, AnnualTariff::calculate(Money::cents($upper) + 1, $tariff)['row']);
            }
        }
    }

    public function test_multiple_employers_share_exemption_and_do_not_duplicate_benefits(): void
    {
        $result = (new EstimateCalculator)->calculate(self::input([
            self::employer('300000.00', '40000.00', '10000.00', '3000.00'),
            self::employer('200000.00', '40000.00', '10000.00', '3000.00'),
        ]), self::parameters());
        $this->assertSame('500000.00', $result['income']['gross']);
        $this->assertSame('20000.00', $result['income']['bonus_in_gross']);
        $this->assertSame('6000.00', $result['income']['vacation_premium_in_gross']);
        $this->assertSame('3394.20', $result['income']['bonus_exempt_assumed']);
        $this->assertSame('1697.10', $result['income']['vacation_exempt_assumed']);
        $this->assertSame('494908.70', $result['income']['taxable_scenario']);
        $this->assertSame('80000.00', $result['income']['isr_withheld']);
        $this->assertSame(6, $result['tax']['row']);
    }

    public function test_funeral_retirement_and_general_limits_apply_all_eight_categories(): void
    {
        $result = (new EstimateCalculator)->calculate(self::input(
            [self::employer('400000.00', '50000.00')],
            ['medical' => '60000.00', 'funeral' => '50000.00', 'donations' => '9000.00',
                'retirement' => '50000.00', 'tuition' => '15000.00', 'medical_insurance' => '60000.00']
        ), self::parameters());
        $deductions = $result['deductions'];
        $this->assertSame('60000.00', $deductions['general_limit']);
        $this->assertSame('40000.00', $deductions['retirement_limit']);
        $this->assertSame('41273.52', $deductions['funeral_limit']);
        $this->assertSame('0.00', $deductions['pending_review_total']);
        $this->assertSame('115000.00', $deductions['considered_scenario']);
        $this->assertSame('400000.00', $result['income']['gross']);
        $this->assertSame('285000.00', $result['tax']['base']);
        $this->assertSame('requires_review', $result['balance']['calculation_status']);
        $this->assertSame('0.00', $deductions['categories']['donations']['considered']);
        $this->assertSame('9000.00', $deductions['categories']['donations']['not_applied_known_limits']);
        $this->assertSame('15000.00', $deductions['categories']['tuition']['considered']);
        $this->assertSame('0.00', $deductions['categories']['tuition']['not_applied_known_limits']);
        $this->assertContains('donations_individual_limits_assumed', array_column($result['warnings'], 'code'));
        $this->assertContains('tuition_deductible_amount_assumed', array_column($result['warnings'], 'code'));
    }

    public function test_donations_use_the_general_remainder_and_tuition_is_outside_it(): void
    {
        $result = (new EstimateCalculator)->calculate(self::input(
            [self::employer('100000.00', '10000.00')],
            ['medical' => '10000.01', 'donations' => '10000.01', 'tuition' => '25000.01']
        ), self::parameters());
        $deductions = $result['deductions'];
        $this->assertSame('15000.00', $deductions['general_limit']);
        $this->assertSame('15000.00', $deductions['general_considered']);
        $this->assertSame('4999.99', $deductions['categories']['donations']['considered']);
        $this->assertSame('5000.02', $deductions['categories']['donations']['not_applied_known_limits']);
        $this->assertSame('25000.01', $deductions['categories']['tuition']['considered']);
        $this->assertSame('40000.01', $deductions['considered_scenario']);
        $this->assertSame('59999.99', $result['tax']['base']);
        $this->assertSame('0.00', $deductions['pending_review_total']);
    }

    public function test_ten_employers_use_one_five_uma_general_cap_and_a_separate_retirement_cap(): void
    {
        $result = (new EstimateCalculator)->calculate(self::input(
            array_fill(0, 10, self::employer('200000.00')),
            ['medical' => '300000.00', 'retirement' => '300000.00']
        ), self::parameters());

        // Independent exercise: min(15% × 2,000,000, 206,367.60) +
        // min(10% × 2,000,000, 206,367.60) = 406,367.60.
        $this->assertSame('2000000.00', $result['income']['gross']);
        $this->assertSame('206367.60', $result['deductions']['general_limit']);
        $this->assertSame('200000.00', $result['deductions']['retirement_limit']);
        $this->assertSame('406367.60', $result['deductions']['considered_scenario']);
        $this->assertSame('1593632.40', $result['tax']['base']);
        $this->assertSame('422802.35', $result['tax']['annual_tax']);
    }

    public function test_scenario_can_be_favor_cargo_or_zero_and_zero_income_has_no_tariff_row(): void
    {
        $calculator = new EstimateCalculator;
        $parameters = self::parameters();
        $cargo = $calculator->calculate(self::input([self::employer('100000.00')]), $parameters);
        $tax = $cargo['tax']['annual_tax'];
        $favor = $calculator->calculate(self::input([self::employer('100000.00', '10000.00')]), $parameters);
        $zero = $calculator->calculate(self::input([self::employer('100000.00', $tax)]), $parameters);
        $empty = $calculator->calculate(self::input([self::employer('0.00')]), $parameters);
        $this->assertSame('cargo', $cargo['balance']['scenario_kind']);
        $this->assertSame('favor', $favor['balance']['scenario_kind']);
        $this->assertSame('sin_diferencia', $zero['balance']['scenario_kind']);
        $this->assertSame('requires_review', $zero['balance']['calculation_status']);
        $this->assertSame('0.00', $empty['tax']['annual_tax']);
        $this->assertNull($empty['tax']['row']);
        $this->assertNull($empty['balance']['effective_rate_percent']);
        $this->assertSame('taxable_scenario', $cargo['balance']['effective_rate_denominator']);
    }

    public function test_cent_precision_is_preserved_in_a_real_bracket(): void
    {
        $result = (new EstimateCalculator)->calculate(self::input([self::employer('100000.01', '0.01')]), self::parameters());
        // Independent arithmetic: 4,461.94 + (100,000.01 − 75,984.56) × 10.88% = 7,074.82.
        $this->assertSame('7074.82', $result['tax']['annual_tax']);
        $this->assertSame('7074.81', $result['balance']['scenario_difference_signed']);
    }
}
