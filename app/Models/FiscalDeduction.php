<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FiscalDeduction extends Model
{
    // Original catalog for version-1 validation. Version 2 uses SimplifiedFiscalForm::CATEGORIES.
    public const CATEGORIES = [
        'medical', 'medical_insurance', 'tuition',
        'mortgage_interest', 'donations', 'retirement',
    ];

    protected $fillable = [
        'category',
        'amount',
        'education_level',
        'beneficiary_reference',
    ];

    protected static function booted(): void
    {
        static::updating(function (FiscalDeduction $deduction): void {
            if ($deduction->isDirty('fiscal_capture_id')) {
                throw new LogicException('A deduction cannot be moved to another capture.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function fiscalCapture(): BelongsTo
    {
        return $this->belongsTo(FiscalCapture::class);
    }
}
