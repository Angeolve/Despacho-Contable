<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FiscalEstimate extends Model
{
    protected $fillable = [
        'fiscal_year', 'calculation_version', 'input_hash', 'input_snapshot',
        'parameter_snapshot', 'result_snapshot', 'warnings', 'calculation_status', 'generated_at',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('An estimate snapshot cannot be changed.'));
        static::deleting(fn () => throw new LogicException('An estimate snapshot cannot be deleted.'));
    }

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'input_snapshot' => 'array',
            'parameter_snapshot' => 'array',
            'result_snapshot' => 'array',
            'warnings' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    public function fiscalCapture(): BelongsTo
    {
        return $this->belongsTo(FiscalCapture::class);
    }
}
