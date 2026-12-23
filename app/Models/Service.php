<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

class Service extends Model
{
    public const TAX_CALCULATOR = 'tax_calculator';

    public const INDIVIDUAL = 'individual';

    public const PACKAGE = 'package';

    public const AUTOMATED = 'automated';

    public const PROFESSIONAL = 'professional';

    public const FIXED = 'fixed';

    public const QUOTE = 'quote';

    protected $fillable = [
        'name', 'name_key', 'description', 'publication_type', 'attention_mode',
        'price_type', 'base_price', 'price_unit', 'tax_display',
        'price_provisional', 'included_services', 'duration_days', 'is_active',
    ];

    protected static function booted(): void
    {
        static::updating(function (Service $service): void {
            if ($service->isDirty('code')) {
                throw new LogicException('El identificador de la publicación no puede cambiar.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'price_provisional' => 'boolean',
            'included_services' => 'array',
            'duration_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public static function nameKey(string $name): string
    {
        return mb_strtolower(Str::ascii(preg_replace('/\s+/u', ' ', trim($name))));
    }

    public function priceLabel(): string
    {
        if ($this->price_type === self::QUOTE) {
            return 'Cotización personalizada';
        }

        [$whole, $cents] = explode('.', $this->base_price ?? '0.00');
        $amount = '$'.preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole).'.'.$cents.' MXN';
        $unit = match ($this->price_unit) {
            'cfdi' => ' por factura (CFDI)',
            'month' => ' mensual',
            default => ' por servicio',
        };

        return $amount.$unit.' + IVA';
    }

    public function priceUnitLabel(): string
    {
        return match ($this->price_unit) {
            'cfdi' => 'Por factura (CFDI)',
            'month' => 'Mensual',
            default => 'Por servicio',
        };
    }
}
