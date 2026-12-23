<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceContract;
use App\Models\PaymentReceipt;
use App\Services\CommerceGate;
use App\Services\ContractPricing;
use App\Services\PaymentConcept;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ServiceContractController extends Controller
{
    public function index(Request $request): View
    {
        if (! Schema::hasTable('service_contracts')) {
            return view('client.coming-soon', [
                'title' => 'Mis servicios', 'icon' => 'services',
                'heading' => 'Tus servicios, en un mismo lugar',
                'description' => 'Aquí podrás consultar tus servicios cuando se habilite la contratación.',
            ]);
        }
        $contracts = ServiceContract::query()->where('user_id', $request->user()->id)
            ->latest()->paginate(10);

        return view('client.contracts.index', compact('contracts'));
    }

    public function summary(Request $request, Service $service, CommerceGate $gate, ContractPricing $pricing): View
    {
        abort_unless($gate->allows($request->user()), 403);
        abort_unless(Schema::hasTable('service_contracts'), 503);
        $this->assertAvailable($service);
        $amounts = $pricing->forService($service);
        $snapshot = $this->snapshot($service);
        $nonce = bin2hex(random_bytes(24));
        $token = Crypt::encryptString(json_encode([
            'service_id' => $service->id,
            'user_id' => $request->user()->id,
            'hash' => $this->termsHash($snapshot, $amounts, $gate->bank()),
            'nonce' => $nonce,
            'expires' => now()->addMinutes(20)->timestamp,
        ], JSON_THROW_ON_ERROR));

        return view('client.contracts.summary', compact('service', 'snapshot', 'amounts', 'token', 'gate'));
    }

    public function store(Request $request, Service $service, CommerceGate $gate, ContractPricing $pricing): RedirectResponse
    {
        abort_unless($gate->allows($request->user()), 403);
        abort_unless(Schema::hasTable('service_contracts'), 503);
        $validated = $request->validate(['confirmation_token' => ['required', 'string', 'max:2048']]);
        try {
            $token = json_decode(Crypt::decryptString($validated['confirmation_token']), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(419, 'La confirmación expiró. Revisa el resumen nuevamente.');
        }
        abort_unless(is_array($token) && ($token['service_id'] ?? null) === $service->id
            && ($token['user_id'] ?? null) === $request->user()->id
            && is_string($token['nonce'] ?? null) && preg_match('/^[a-f0-9]{48}$/D', $token['nonce'])
            && is_string($token['hash'] ?? null) && (int) ($token['expires'] ?? 0) >= now()->timestamp, 419);
        $key = hash('sha256', $token['nonce']);
        $existing = ServiceContract::query()->where('user_id', $request->user()->id)->where('confirmation_key', $key)->first();
        if ($existing) {
            return redirect()->route('client.contracts.show', $existing);
        }

        try {
            $contract = DB::transaction(function () use ($request, $service, $gate, $pricing, $token, $key) {
                $current = Service::query()->whereKey($service->id)->lockForUpdate()->firstOrFail();
                $this->assertAvailable($current);
                $amounts = $pricing->forService($current);
                $snapshot = $this->snapshot($current);
                if (! hash_equals($this->termsHash($snapshot, $amounts, $gate->bank()), $token['hash'])) {
                    return null;
                }

                return ServiceContract::create([
                    'user_id' => $request->user()->id,
                    'service_id' => $current->id,
                    'internal_reference' => 'WB-'.Str::ulid(),
                    'payment_concept' => PaymentConcept::make(trim($request->user()->name.' '.$request->user()->last_name), $snapshot),
                    'confirmation_key' => $key,
                    'service_snapshot' => $snapshot,
                    'bank_snapshot' => $gate->bank(),
                    ...$amounts,
                    'status' => ServiceContract::PENDING_PAYMENT,
                ]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $contract = ServiceContract::query()->where('user_id', $request->user()->id)->where('confirmation_key', $key)->first();
            if (! $contract) {
                throw $exception;
            }
        }

        if ($contract === null) {
            return redirect()->route('client.contracts.summary', $service->code)
                ->with('conditions_changed', 'El precio o las condiciones cambiaron. Revisa el nuevo resumen antes de confirmar.');
        }

        return redirect()->route('client.contracts.show', $contract)
            ->with('success', 'Contratación registrada. Usa la referencia al realizar tu pago.');
    }

    public function show(Request $request, ServiceContract $contract, CommerceGate $gate): View
    {
        $this->assertOwner($request, $contract);
        $contract->load(['receipts' => fn ($query) => $query->orderBy('attempt_number')]);

        return view('client.contracts.show', compact('contract', 'gate'));
    }

    public function upload(Request $request, ServiceContract $contract): RedirectResponse
    {
        $this->assertOwner($request, $contract);
        $data = $request->validate([
            'receipt' => ['required', 'file', 'max:'.config('commerce.receipt_max_kib'),
                'extensions:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png'],
        ]);
        $file = $data['receipt'];
        $mime = $file->getMimeType();
        if (in_array($mime, ['image/jpeg', 'image/png'], true)) {
            abort_unless(@getimagesize($file->getRealPath()) !== false, 422, 'El contenido de la imagen no es válido.');
        } else {
            $handle = fopen($file->getRealPath(), 'rb');
            $header = fread($handle, 5);
            fseek($handle, -min(1024, $file->getSize()), SEEK_END);
            $tail = stream_get_contents($handle);
            fclose($handle);
            abort_unless($header === '%PDF-' && str_contains($tail, '%%EOF'), 422, 'El contenido del PDF no es válido.');
        }

        $path = null;
        try {
            DB::transaction(function () use ($request, $contract, $file, $mime, &$path) {
                $current = ServiceContract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();
                $this->assertOwner($request, $current);
                abort_unless(in_array($current->status, [ServiceContract::PENDING_PAYMENT, ServiceContract::PAYMENT_REJECTED], true), 409);
                $extension = $mime === 'application/pdf' ? 'pdf' : ($mime === 'image/png' ? 'png' : 'jpg');
                $path = $current->id.'/'.Str::ulid().'.'.$extension;
                abort_unless(Storage::disk('payment_receipts')->putFileAs((string) $current->id, $file, basename($path)) !== false, 500);
                $originalName = Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 240, '');
                $submittedAt = now();
                PaymentReceipt::create([
                    'service_contract_id' => $current->id,
                    'attempt_number' => (int) $current->receipts()->max('attempt_number') + 1,
                    'receipt_path' => $path,
                    'receipt_original_name' => $originalName,
                    'receipt_mime' => $mime,
                    'receipt_size' => $file->getSize(),
                    'submitted_at' => $submittedAt,
                    'review_status' => PaymentReceipt::PENDING,
                ]);
                $current->update([
                    'receipt_path' => $path,
                    'receipt_original_name' => $originalName,
                    'receipt_mime' => $mime,
                    'receipt_size' => $file->getSize(),
                    'receipt_uploaded_at' => $submittedAt,
                    'status' => ServiceContract::PENDING_REVIEW,
                ]);
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('payment_receipts')->delete($path);
            }
            throw $exception;
        }

        return redirect()->route('client.contracts.show', $contract)
            ->with('success', 'Comprobante recibido. El pago está pendiente de revisión.');
    }

    public function cancel(Request $request, ServiceContract $contract): RedirectResponse
    {
        $this->assertOwner($request, $contract);
        DB::transaction(function () use ($request, $contract) {
            $current = ServiceContract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();
            $this->assertOwner($request, $current);
            abort_unless($current->status === ServiceContract::PENDING_PAYMENT && $current->receipt_path === null, 409);
            $current->update(['status' => ServiceContract::CANCELLED, 'cancelled_at' => now()]);
        });

        return redirect()->route('client.contracts.show', $contract)->with('success', 'Contratación cancelada.');
    }

    public function receipt(Request $request, ServiceContract $contract)
    {
        $this->assertOwner($request, $contract);
        abort_unless($contract->receipt_path && Storage::disk('payment_receipts')->exists($contract->receipt_path), 404);

        return Storage::disk('payment_receipts')->download($contract->receipt_path, $contract->receipt_original_name, [
            'Content-Type' => $contract->receipt_mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function receiptHistory(Request $request, ServiceContract $contract, PaymentReceipt $receipt)
    {
        $this->assertOwner($request, $contract);
        abort_unless((int) $receipt->service_contract_id === (int) $contract->id, 404);
        abort_unless(Storage::disk('payment_receipts')->exists($receipt->receipt_path), 404);

        return Storage::disk('payment_receipts')->download($receipt->receipt_path, $receipt->receipt_original_name, [
            'Content-Type' => $receipt->receipt_mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function assertAvailable(Service $service): void
    {
        abort_unless($service->is_active && $service->price_type === Service::FIXED && $service->base_price !== null, 404);
    }

    private function assertOwner(Request $request, ServiceContract $contract): void
    {
        abort_unless((int) $contract->user_id === (int) $request->user()->id, 404);
    }

    private function snapshot(Service $service): array
    {
        return $service->only([
            'code', 'name', 'description', 'publication_type', 'attention_mode',
            'price_unit', 'tax_display', 'price_provisional', 'included_services', 'duration_days',
        ]);
    }

    private function termsHash(array $snapshot, array $amounts, array $bank): string
    {
        return hash('sha256', json_encode([$snapshot, $amounts, $bank], JSON_THROW_ON_ERROR));
    }
}
