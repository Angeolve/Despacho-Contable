<?php

namespace App\Fiscal;

use InvalidArgumentException;

final class AnnualTariff
{
    public static function calculate(int $baseCents, array $rows): array
    {
        if ($baseCents < 0) {
            throw new InvalidArgumentException('Tax base must be nonnegative.');
        }
        if ($baseCents === 0) {
            return ['row' => null, 'lower' => '0.00', 'excess' => '0.00', 'basis_points' => 0,
                'marginal_tax' => '0.00', 'fixed' => '0.00', 'annual_tax' => '0.00'];
        }
        foreach ($rows as $index => $row) {
            $lower = Money::cents($row['lower']);
            $upper = $row['upper'] === null ? PHP_INT_MAX : Money::cents($row['upper']);
            if ($baseCents < $lower || $baseCents > $upper) {
                continue;
            }
            $excess = $baseCents - $lower;
            $marginal = Money::percent($excess, $row['basis_points']);
            $fixed = Money::cents($row['fixed']);

            return [
                'row' => $index, 'lower' => $row['lower'], 'excess' => Money::decimal($excess),
                'basis_points' => $row['basis_points'], 'marginal_tax' => Money::decimal($marginal),
                'fixed' => $row['fixed'], 'annual_tax' => Money::decimal($fixed + $marginal),
            ];
        }

        throw new InvalidArgumentException('No annual ISR bracket matches the tax base.');
    }
}
