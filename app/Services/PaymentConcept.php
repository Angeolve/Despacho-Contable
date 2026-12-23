<?php

namespace App\Services;

use App\Models\Service;
use Illuminate\Support\Str;

final class PaymentConcept
{
    public static function make(string $customerName, array $serviceSnapshot): string
    {
        $customer = self::plain($customerName);
        $customer = Str::limit($customer !== '' ? $customer : 'Cliente', 80, '');
        $name = self::plain((string) ($serviceSnapshot['name'] ?? 'Servicio'));
        $short = ($serviceSnapshot['code'] ?? null) === Service::TAX_CALCULATOR
            ? 'Calculadora'
            : implode(' ', array_slice(explode(' ', $name !== '' ? $name : 'Servicio'), 0, 2));

        return $customer.' - '.Str::limit($short, 45, '');
    }

    private static function plain(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 ]/', '', Str::ascii($value))));
    }
}
