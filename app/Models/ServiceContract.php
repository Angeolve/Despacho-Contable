<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class ServiceContract extends Model
{
    public const PENDING_PAYMENT = 'pending_payment';

    public const PENDING_REVIEW = 'pending_review';

    public const CANCELLED = 'cancelled';

    public const PAYMENT_CONFIRMED = 'payment_confirmed';

    public const PAYMENT_REJECTED = 'payment_rejected';

    protected $fillable = [
        'user_id', 'service_id', 'internal_reference', 'confirmation_key',
        'service_snapshot', 'bank_snapshot', 'payment_concept', 'payment_folio',
        'base_price', 'vat_rate', 'vat_amount', 'total_amount', 'status',
        'receipt_path', 'receipt_original_name', 'receipt_mime', 'receipt_size',
        'receipt_uploaded_at', 'cancelled_at', 'payment_confirmed_by',
        'payment_confirmed_at', 'service_started_at', 'service_ends_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (ServiceContract $contract): void {
            foreach (['user_id', 'service_id', 'internal_reference', 'confirmation_key', 'service_snapshot', 'bank_snapshot', 'payment_concept', 'base_price', 'vat_rate', 'vat_amount', 'total_amount'] as $field) {
                if ($contract->isDirty($field)) {
                    throw new LogicException('Las condiciones originales de la contratación no pueden modificarse.');
                }
            }
            foreach (['payment_folio', 'payment_confirmed_by', 'payment_confirmed_at', 'service_started_at', 'service_ends_at'] as $field) {
                if ($contract->getOriginal($field) !== null && $contract->isDirty($field)) {
                    throw new LogicException('La confirmación del pago no puede modificarse.');
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'service_snapshot' => 'array',
            'bank_snapshot' => 'encrypted:array',
            'base_price' => 'decimal:2',
            'vat_rate' => 'decimal:4',
            'vat_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'receipt_uploaded_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'payment_confirmed_at' => 'datetime',
            'service_started_at' => 'datetime',
            'service_ends_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PaymentReceipt::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_confirmed_by');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PENDING_PAYMENT => 'Pendiente de pago',
            self::PENDING_REVIEW => 'Pendiente de revisión',
            self::CANCELLED => 'Cancelado',
            self::PAYMENT_CONFIRMED => 'Pago confirmado',
            self::PAYMENT_REJECTED => 'Pago rechazado',
            default => 'Estado por actualizar',
        };
    }
}
