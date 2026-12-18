<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class FiscalCapture extends Model
{
    public const DRAFT = 'draft';

    public const READY = 'ready';

    protected $fillable = [
        'institution_type',
        'employer_count',
        'scope_confirmed',
        'worked_full_year',
        'simultaneous_employers',
        'changed_employment',
        'has_deductions',
    ];

    protected $attributes = [
        'status' => self::DRAFT,
    ];

    protected static function booted(): void
    {
        static::creating(function (FiscalCapture $capture): void {
            // The browser cannot select the exercise. Store a server-side snapshot.
            $capture->fiscal_year = config('fiscal.fiscal_year');
        });

        static::updating(function (FiscalCapture $capture): void {
            if ($capture->isDirty(['user_id', 'fiscal_year'])) {
                throw new LogicException('The owner and fiscal year of a capture cannot be changed.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'form_version' => 'integer',
            'employer_count' => 'integer',
            'scope_confirmed' => 'boolean',
            'worked_full_year' => 'boolean',
            'simultaneous_employers' => 'boolean',
            'changed_employment' => 'boolean',
            'has_deductions' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function employers(): HasMany
    {
        return $this->hasMany(FiscalEmployer::class);
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(FiscalDeduction::class);
    }

    public function estimates(): HasMany
    {
        return $this->hasMany(FiscalEstimate::class);
    }
}
