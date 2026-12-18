<?php

namespace App\Support;

use App\Fiscal\Money;

final class FiscalMoneyInput
{
    public static function normalize(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }
        if (! is_string($value)) {
            return null;
        }
        $value = preg_replace('/^\s+|\s+$/u', '', $value);
        if ($value === null || $value === '') {
            return '0.00';
        }
        if (str_starts_with($value, '$')) {
            $value = preg_replace('/^\$\s*/u', '', $value);
        }
        if (! preg_match('/^(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d{1,2})?$|^\.\d{1,2}$/D', $value)) {
            return null;
        }
        $plain = str_replace(',', '', $value);
        if (str_starts_with($plain, '.')) {
            $plain = '0'.$plain;
        }
        $parts = explode('.', $plain, 2);
        if (strlen($parts[0]) > 12) {
            return null;
        }

        return Money::decimal(Money::cents($plain));
    }
}
