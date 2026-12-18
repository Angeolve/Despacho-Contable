<?php

namespace Tests\Unit;

use App\Support\FiscalMoneyInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FiscalMoneyInputTest extends TestCase
{
    public static function valid(): array
    {
        return [
            'blank' => ['', '0.00'], 'null' => [null, '0.00'], 'zero' => ['0', '0.00'],
            'integer' => ['3400', '3400.00'], 'grouped' => ['3,400', '3400.00'],
            'one decimal' => ['3400.5', '3400.50'], 'two decimals' => ['3,400.50', '3400.50'],
            'leading decimal' => ['.50', '0.50'], 'small amount' => ['0.50', '0.50'],
            'copied amount' => [' $ 1,250,000.99 ', '1250000.99'],
            'technical maximum' => ['999,999,999,999.99', '999999999999.99'],
        ];
    }

    #[DataProvider('valid')]
    public function test_valid_money_normalizes_to_exact_decimal_strings(mixed $input, string $expected): void
    {
        $this->assertSame($expected, FiscalMoneyInput::normalize($input));
    }

    public static function invalid(): array
    {
        return [
            ['-1'], ['1.001'], ['3,40'], ['3.400,50'], ['1e3'], ['NaN'], ['1..2'],
            ['ABC'], ['😀'], ['1000000000000'], ['1 000'], ['1,23,000'], [['100']],
        ];
    }

    #[DataProvider('invalid')]
    public function test_invalid_money_is_never_silently_turned_into_zero(mixed $input): void
    {
        $this->assertNull(FiscalMoneyInput::normalize($input));
    }
}
