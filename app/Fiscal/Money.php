<?php

namespace App\Fiscal;

use InvalidArgumentException;
use OverflowException;

final class Money
{
    public static function cents(string $value): int
    {
        if (! preg_match('/^\d{1,15}(?:\.\d{1,2})?$/D', $value)) {
            throw new InvalidArgumentException('Invalid decimal amount.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = (int) $whole;
        if ($whole > intdiv(PHP_INT_MAX, 100)) {
            throw new OverflowException('Amount exceeds integer capacity.');
        }

        return $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function decimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return $sign.intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function percent(int $cents, int $basisPoints): int
    {
        if ($cents < 0 || $basisPoints < 0 || ($basisPoints > 0 && $cents > intdiv(PHP_INT_MAX - 5000, $basisPoints))) {
            throw new OverflowException('Percentage exceeds integer capacity.');
        }

        return intdiv($cents * $basisPoints + 5000, 10000);
    }
}
