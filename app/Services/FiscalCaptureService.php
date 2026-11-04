<?php

namespace App\Services;

use App\Models\FiscalCapture;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class FiscalCaptureService
{
    public function __construct(private FiscalCaptureValidator $validator) {}

    public function start(User $user): void
    {
        Gate::forUser($user)->authorize('create', FiscalCapture::class);
    }

    public function open(User $user, int $id): FiscalCapture
    {
        $this->start($user);
        $capture = $user->fiscalCaptures()->with(['employers' => fn ($query) => $query->orderBy('position'), 'deductions' => fn ($query) => $query->orderBy('id')])->findOrFail($id);
        Gate::forUser($user)->authorize('view', $capture);

        return $capture;
    }

    public function revision(FiscalCapture $capture): string
    {
        return hash_hmac('sha256', serialize([$capture->getAttributes(), $capture->employers->toArray(), $capture->deductions->toArray()]), config('app.key'));
    }

    public function save(User $user, ?int $id, int $step, string $intent, array $data): FiscalCapture
    {
        $this->start($user);
        abort_unless($step >= 1 && $step <= 6 && in_array($intent, ['draft', 'continue', 'previous', 'finalize'], true), 422);
        abort_unless($id !== null || $step === 1, 422);
        abort_if($intent === 'finalize' && $step !== 6, 422);

        return $user->getConnection()->transaction(function () use ($user, $id, $step, $intent, $data): FiscalCapture {
            $capture = $id === null ? null : $user->fiscalCaptures()->lockForUpdate()->findOrFail($id);
            if ($capture) {
                Gate::forUser($user)->authorize('update', $capture);
                abort_unless(($capture->form_version ?? 1) === 1, 404);
                $capture->load(['employers' => fn ($query) => $query->orderBy('position'), 'deductions' => fn ($query) => $query->orderBy('id')]);
                if (! is_string($data['revision'] ?? null) || ! hash_equals($this->revision($capture), $data['revision'])) {
                    throw ValidationException::withMessages(['revision' => 'La captura cambió en otra pestaña. Revisa los datos actuales antes de volver a guardar.'])->status(409);
                }
                if ($capture->fiscal_year !== (int) config('fiscal.fiscal_year')) {
                    throw ValidationException::withMessages(['fiscal_year' => 'Esta captura pertenece a otro ejercicio y no puede utilizarse para el ejercicio actual.']);
                }
            }
            $values = $this->validator->validate($data, $step, $intent === 'continue', $capture);
            unset($values['confirm_reduction']);
            if ($capture === null) {
                $capture = $user->fiscalCaptures()->create($values);
            } elseif ($step === 1 || $step === 2) {
                $capture->fill($values);
            }
            if ($step === 1 && $capture->employer_count !== null) {
                $capture->employers()->where('position', '>', $capture->employer_count)->delete();
                for ($position = 1; $position <= $capture->employer_count; $position++) {
                    $capture->employers()->firstOrCreate(['position' => $position]);
                }
            } elseif ($step === 3 || $step === 4) {
                foreach ($values['employers'] ?? [] as $index => $row) {
                    if ($step === 4) {
                        $row['isr_withheld'] = ($row['isr_state'] ?? null) === 'known' ? ($row['isr_withheld'] ?? null) : null;
                        $row['employment_subsidy'] = ($row['subsidy_state'] ?? null) === 'known' ? ($row['employment_subsidy'] ?? null) : null;
                    }
                    $capture->employers()->where('position', $index + 1)->firstOrFail()->fill($row)->save();
                }
            } elseif ($step === 5) {
                $capture->has_deductions = $values['has_deductions'] ?? null;
                $capture->deductions()->delete();
                foreach ($values['deductions'] ?? [] as $row) {
                    $capture->deductions()->create($row);
                }
            }
            $capture->status = FiscalCapture::DRAFT;
            if ($intent === 'finalize') {
                $capture->load(['employers' => fn ($query) => $query->orderBy('position'), 'deductions' => fn ($query) => $query->orderBy('id')]);
                $this->assertReady($capture);
                $capture->status = FiscalCapture::READY;
            }
            $capture->save();

            return $capture->fresh(['employers' => fn ($query) => $query->orderBy('position'), 'deductions' => fn ($query) => $query->orderBy('id')]);
        });
    }

    public function assertReady(FiscalCapture $capture): void
    {
        $errors = [];
        for ($step = 1; $step <= 5; $step++) {
            try {
                $this->validator->validate($this->data($capture, $step), $step, true, $capture, true);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    $errors['step_'.$step.'.'.$field] = $messages;
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public function data(FiscalCapture $capture, int $step): array
    {
        return match ($step) {
            1 => $capture->only(['institution_type', 'employer_count', 'scope_confirmed']),
            2 => $capture->only(['worked_full_year', 'simultaneous_employers', 'changed_employment']),
            3 => ['employers' => $capture->employers->map->only(['label', 'taxable_income', 'exempt_income'])->all()],
            4 => ['employers' => $capture->employers->map->only(['isr_state', 'isr_withheld', 'subsidy_state', 'employment_subsidy'])->all()],
            5 => ['has_deductions' => $capture->has_deductions, 'selected_categories' => $capture->deductions->pluck('category')->unique()->values()->all(), 'deductions' => $capture->deductions->map->only(['category', 'amount', 'education_level', 'beneficiary_reference'])->all()],
            default => [],
        };
    }
}
