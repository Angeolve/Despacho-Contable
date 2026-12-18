<?php

namespace App\Support;

use App\Fiscal\Money;

final class FiscalEstimateDisplay
{
    public static function money(string $decimal): string
    {
        if (! preg_match('/^-?\d+\.\d{2}$/D', $decimal)) {
            throw new \InvalidArgumentException('Expected a stored decimal amount.');
        }

        $negative = str_starts_with($decimal, '-');
        [$whole, $fraction] = explode('.', ltrim($decimal, '-'), 2);
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);

        return ($negative ? '−' : '').'$'.$grouped.'.'.$fraction;
    }

    public static function percentage(int $basisPoints): string
    {
        return Money::decimal($basisPoints).' %';
    }

    public static function totalExempt(array $income): string
    {
        return Money::decimal(Money::cents($income['bonus_exempt_assumed'])
            + Money::cents($income['vacation_exempt_assumed']));
    }

    public static function balanceLabel(string $kind): string
    {
        return match ($kind) {
            'favor' => 'Posible saldo a favor',
            'cargo' => 'Posible saldo a cargo',
            'sin_diferencia' => 'Resultado sin diferencia',
            default => throw new \InvalidArgumentException('Unknown balance type.'),
        };
    }
}
