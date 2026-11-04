<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FiscalEmployer extends Model
{
    protected $fillable = [
        'position',
        'label',
        'taxable_income',
        'exempt_income',
        'isr_state',
        'isr_withheld',
        'subsidy_state',
        'employment_subsidy',
        'annual_gross_income',
        'annual_bonus',
        'vacation_premium',
    ];

    protected static function booted(): void
    {
        static::updating(function (FiscalEmployer $employer): void {
            if ($employer->isDirty('fiscal_capture_id')) {
                throw new LogicException('An employer cannot be moved to another capture.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'taxable_income' => 'decimal:2',
            'exempt_income' => 'decimal:2',
            'isr_withheld' => 'decimal:2',
            'employment_subsidy' => 'decimal:2',
            'annual_gross_income' => 'decimal:2',
            'annual_bonus' => 'decimal:2',
            'vacation_premium' => 'decimal:2',
        ];
    }

    public function fiscalCapture(): BelongsTo
    {
        return $this->belongsTo(FiscalCapture::class);
    }
}
