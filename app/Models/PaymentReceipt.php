<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentReceipt extends Model
{
    public const PENDING = 'pending';

    public const CONFIRMED = 'confirmed';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'service_contract_id', 'attempt_number', 'receipt_path', 'receipt_original_name',
        'receipt_mime', 'receipt_size', 'submitted_at', 'review_status',
        'reviewed_by', 'reviewed_at', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(ServiceContract::class, 'service_contract_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function statusLabel(): string
    {
        return match ($this->review_status) {
            self::PENDING => 'Pendiente de revisión',
            self::CONFIRMED => 'Confirmado',
            self::REJECTED => 'Rechazado',
            default => 'Sin estado',
        };
    }
}
