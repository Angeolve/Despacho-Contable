<?php

namespace App\Services;

use App\Fiscal\EstimateCalculator;
use App\Fiscal\Money;
use App\Models\FiscalCapture;
use App\Models\FiscalEstimate;
use App\Models\User;
use App\Support\SimplifiedFiscalForm;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class FiscalEstimateService
{
    public function __construct(private EstimateCalculator $calculator, private FiscalCaptureService $captures) {}

    public function generate(User $user, int $captureId): FiscalEstimate
    {
        $this->captures->start($user);

        return $user->getConnection()->transaction(function () use ($user, $captureId): FiscalEstimate {
            $capture = $user->fiscalCaptures()->lockForUpdate()->findOrFail($captureId);
            Gate::forUser($user)->authorize('view', $capture);
            abort_unless($capture->form_version === 2, 404);
            if ($capture->status !== FiscalCapture::READY) {
                throw ValidationException::withMessages(['capture' => 'Finaliza y revisa la captura antes de generar una estimación.']);
            }
            $parameters = config('fiscal_years.'.$capture->fiscal_year);
            if (! is_array($parameters)) {
                throw ValidationException::withMessages(['fiscal_year' => 'No hay parámetros fiscales para el ejercicio de esta captura.']);
            }
            $capture->load([
                'employers' => fn ($query) => $query->orderBy('position'),
                'deductions' => fn ($query) => $query->orderBy('id'),
            ]);
            $input = $this->inputSnapshot($capture, $user);
            $hash = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existing = $capture->estimates()->where('input_hash', $hash)
                ->where('calculation_version', $parameters['version'])->first();
            if ($existing) {
                if ($existing->parameter_snapshot !== $parameters) {
                    throw new \LogicException('Fiscal parameters changed without a calculation version change.');
                }

                return $existing;
            }
            $calculated = $this->calculator->calculate($input, $parameters);

            return $capture->estimates()->create([
                'fiscal_year' => $capture->fiscal_year,
                'calculation_version' => $parameters['version'],
                'input_hash' => $hash,
                'input_snapshot' => $input,
                'parameter_snapshot' => $parameters,
                'result_snapshot' => array_diff_key($calculated, ['warnings' => true]),
                'warnings' => $calculated['warnings'],
                'calculation_status' => $calculated['balance']['calculation_status'],
                'generated_at' => now(),
            ]);
        });
    }

    public function findHistorical(User $user, int $estimateId): FiscalEstimate
    {
        // History access is separate from authorization to generate another estimate.
        $estimate = FiscalEstimate::query()->whereHas('fiscalCapture', fn ($query) => $query->where('user_id', $user->id))
            ->with('fiscalCapture')->findOrFail($estimateId);
        Gate::forUser($user)->authorize('view', $estimate);

        return $estimate;
    }

    private function inputSnapshot(FiscalCapture $capture, User $user): array
    {
        if ($capture->employers->count() < 1 || $capture->employers->count() > config('fiscal.max_employers')) {
            throw ValidationException::withMessages(['employers' => 'La captura no tiene una lista válida de patrones.']);
        }
        $employers = [];
        foreach ($capture->employers as $index => $employer) {
            if ($employer->position !== $index + 1) {
                throw ValidationException::withMessages(['employers' => 'El orden de patrones no es válido.']);
            }
            $row = ['position' => $employer->position];
            foreach (array_keys(SimplifiedFiscalForm::EMPLOYER_FIELDS) as $field) {
                $row[$field] = $this->requiredMoney($employer->$field, $field);
            }
            $employers[] = $row;
        }
        $deductions = [];
        foreach (array_keys(SimplifiedFiscalForm::CATEGORIES) as $category) {
            $rows = $capture->deductions->where('category', $category);
            if ($rows->count() !== 1) {
                throw ValidationException::withMessages(['deductions' => 'La captura debe tener un importe por categoría.']);
            }
            $deductions[$category] = $this->requiredMoney($rows->first()->amount, $category);
        }
        if ($capture->deductions->count() !== count(SimplifiedFiscalForm::CATEGORIES)) {
            throw ValidationException::withMessages(['deductions' => 'La captura contiene categorías inesperadas.']);
        }

        return [
            'taxpayer_name' => trim($user->name.' '.$user->last_name),
            'employers' => $employers,
            'deductions' => $deductions,
        ];
    }

    private function requiredMoney(?string $value, string $field): string
    {
        if ($value === null) {
            throw ValidationException::withMessages([$field => 'La captura contiene un importe pendiente.']);
        }

        return Money::decimal(Money::cents($value));
    }
}
