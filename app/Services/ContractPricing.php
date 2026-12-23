<?php

namespace App\Services;

use App\Models\Service;
use RuntimeException;

class ContractPricing
{
    public function forService(Service $service): array
    {
        $price = (string) $service->base_price;
        if ($service->price_type !== Service::FIXED || ! preg_match('/^[0-9]{1,12}\.[0-9]{2}$/D', $price)) {
            throw new RuntimeException('El servicio no tiene un precio fijo válido.');
        }

        [$whole, $fraction] = explode('.', $price);
        $baseCents = (int) $whole * 100 + (int) $fraction;
        $rate = (int) config('commerce.vat_rate_basis_points');
        if ($rate !== 1600) {
            throw new RuntimeException('La tasa de IVA configurada no coincide con la aprobada.');
        }
        $vatCents = intdiv($baseCents * $rate + 5000, 10000);
        if ($baseCents + $vatCents > 99999999999999) {
            throw new RuntimeException('El total supera el límite monetario admitido.');
        }

        return [
            'base_price' => $this->decimal($baseCents),
            'vat_rate' => '0.1600',
            'vat_amount' => $this->decimal($vatCents),
            'total_amount' => $this->decimal($baseCents + $vatCents),
        ];
    }

    private function decimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
