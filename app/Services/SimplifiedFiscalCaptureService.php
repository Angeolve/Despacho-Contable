<?php

namespace App\Services;

use App\Models\FiscalCapture;
use App\Models\User;
use App\Support\SimplifiedFiscalForm as Form;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SimplifiedFiscalCaptureService
{
    public function __construct(private FiscalCaptureService $access, private SimplifiedFiscalCaptureValidator $validator) {}

    public function reviewToken(FiscalCapture $capture): string
    {
        return hash_hmac('sha256', 'review:'.$this->access->revision($capture), config('app.key'));
    }

    public function data(FiscalCapture $capture): array
    {
        return [
            'employers' => $capture->employers->map->only(array_keys(Form::EMPLOYER_FIELDS))->all(),
            'deductions' => $capture->deductions->pluck('amount', 'category')->all(),
        ];
    }

    public function save(User $user, ?int $id, string $intent, array $data): FiscalCapture
    {
        $this->access->start($user);
        abort_unless(in_array($intent, ['draft', 'review', 'finalize'], true), 422);
        abort_if($id === null && $intent === 'finalize', 422);

        return $user->getConnection()->transaction(function () use ($user, $id, $intent, $data): FiscalCapture {
            $capture = $id === null ? null : $user->fiscalCaptures()->lockForUpdate()->findOrFail($id);
            if ($capture) {
                Gate::forUser($user)->authorize('update', $capture);
                abort_unless($capture->form_version === 2, 404);
                $capture->load(['employers' => fn ($query) => $query->orderBy('position'), 'deductions' => fn ($query) => $query->orderBy('id')]);
                if (! is_string($data['revision'] ?? null) || ! hash_equals($this->access->revision($capture), $data['revision'])) {
                    throw ValidationException::withMessages(['revision' => 'La captura cambió en otra pestaña. Recarga y revisa los datos actuales antes de guardar.'])->status(409);
                }
                if ($capture->fiscal_year !== (int) config('fiscal.fiscal_year')) {
                    throw ValidationException::withMessages(['fiscal_year' => 'Esta captura pertenece a otro ejercicio y conserva sus datos originales.']);
                }
            }
            if ($intent === 'finalize') {
                if (! is_string($data['review_token'] ?? null) || ! hash_equals($this->reviewToken($capture), $data['review_token'])) {
                    throw ValidationException::withMessages(['review_token' => 'Abre la revisión breve antes de finalizar esta captura.']);
                }
                // Finalization validates stored information; request amounts cannot change the review.
                foreach (array_diff(array_keys($data), ['_token', 'intent', 'revision', 'review_token']) as $field) {
                    throw ValidationException::withMessages([$field => 'Guarda los cambios y vuelve a revisar antes de finalizar.']);
                }
                $values = $this->validator->validate($this->data($capture), true);
                foreach ($capture->employers as $index => $employer) {
                    $employer->update($values['employers'][$index]);
                }
                foreach ($capture->deductions as $deduction) {
                    $deduction->update(['amount' => $values['deductions'][$deduction->category]]);
                }
                $capture->status = FiscalCapture::READY;
                $capture->save();

                return $capture->fresh(['employers' => fn ($query) => $query->orderBy('position'), 'deductions' => fn ($query) => $query->orderBy('id')]);
            }
            $values = $this->validator->validate($data, false);
            if ($capture === null) {
                $capture = new FiscalCapture;
                $capture->user()->associate($user);
                $capture->form_version = 2;
                $capture->save();
            }
            $rows = $values['employers'] ?? [[]];
            $capture->employers()->delete();
            foreach ($rows as $index => $row) {
                $attributes = array_fill_keys(array_keys(Form::EMPLOYER_FIELDS), '0.00');
                $capture->employers()->create([...$attributes, ...$row, 'position' => $index + 1]);
            }
            $capture->deductions()->delete();
            foreach (Form::CATEGORIES as $category => $label) {
                $capture->deductions()->create(['category' => $category, 'amount' => $values['deductions'][$category] ?? '0.00']);
            }
            $capture->employer_count = count($rows);
            $capture->status = FiscalCapture::DRAFT;
            $capture->save();

            return $capture->fresh(['employers' => fn ($query) => $query->orderBy('position'), 'deductions' => fn ($query) => $query->orderBy('id')]);
        });
    }
}
