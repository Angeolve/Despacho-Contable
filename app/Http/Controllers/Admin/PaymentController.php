<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentReceipt;
use App\Models\ServiceContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        if (! Schema::hasTable('payment_receipts')) {
            return view('admin.coming-soon', [
                'title' => 'Pagos', 'icon' => 'payments',
                'description' => 'La revisión de pagos estará disponible después de aplicar su migración.',
            ]);
        }
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:pending_review,payment_confirmed,payment_rejected'],
        ]);
        $term = trim($filters['q'] ?? '');
        $states = [ServiceContract::PENDING_REVIEW, ServiceContract::PAYMENT_CONFIRMED, ServiceContract::PAYMENT_REJECTED];
        $counts = ServiceContract::query()->whereIn('status', $states)
            ->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status');
        $payments = ServiceContract::query()->with('user')->whereIn('status', $states)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($term !== '', function ($query) use ($term) {
                $query->where(function ($nested) use ($term) {
                    $nested->where('internal_reference', 'like', '%'.$term.'%')
                        ->orWhere('payment_folio', 'like', '%'.$term.'%')
                        ->orWhere('payment_concept', 'like', '%'.$term.'%')
                        ->orWhere('service_snapshot', 'like', '%'.$term.'%')
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%'));
                });
            })->orderByDesc('receipt_uploaded_at')->paginate(12)->withQueryString();

        return view('admin.payments.index', compact('payments', 'counts', 'term', 'filters'));
    }

    public function show(ServiceContract $contract): View
    {
        abort_unless(Schema::hasTable('payment_receipts'), 503);
        abort_unless(in_array($contract->status, [ServiceContract::PENDING_REVIEW, ServiceContract::PAYMENT_CONFIRMED, ServiceContract::PAYMENT_REJECTED], true), 404);
        $contract->load(['user', 'confirmedBy', 'receipts' => fn ($query) => $query->with('reviewer')->orderBy('attempt_number')]);
        $currentReceipt = $contract->receipts->last();

        return view('admin.payments.show', compact('contract', 'currentReceipt'));
    }

    public function confirm(Request $request, ServiceContract $contract): RedirectResponse
    {
        $data = $request->validate([
            'receipt_id' => ['required', 'integer', 'min:1'],
            'bank_credit_verified' => ['accepted'],
        ]);
        DB::transaction(function () use ($request, $contract, $data): void {
            $current = ServiceContract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->status === ServiceContract::PENDING_REVIEW && $current->payment_folio === null, 409);
            $receipt = $current->receipts()->orderByDesc('attempt_number')->lockForUpdate()->firstOrFail();
            abort_unless($receipt->id === (int) $data['receipt_id'] && $receipt->review_status === PaymentReceipt::PENDING
                && $receipt->receipt_path === $current->receipt_path, 409);
            $confirmedAt = now();
            $duration = ($current->service_snapshot['code'] ?? null) === 'basic_package'
                ? (int) ($current->service_snapshot['duration_days'] ?? 0) : 0;
            $receipt->update([
                'review_status' => PaymentReceipt::CONFIRMED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => $confirmedAt,
            ]);
            $current->update([
                'status' => ServiceContract::PAYMENT_CONFIRMED,
                'payment_folio' => 'WB-P-'.$confirmedAt->format('Y').'-'.Str::ulid(),
                'payment_confirmed_by' => $request->user()->id,
                'payment_confirmed_at' => $confirmedAt,
                'service_started_at' => $duration > 0 ? $confirmedAt : null,
                'service_ends_at' => $duration > 0 ? $confirmedAt->copy()->addDays($duration) : null,
            ]);
        });

        return redirect()->route('admin.payments.show', $contract)->with('success', 'Pago confirmado y folio definitivo generado.');
    }

    public function reject(Request $request, ServiceContract $contract): RedirectResponse
    {
        $request->merge(['rejection_reason' => trim((string) $request->input('rejection_reason'))]);
        $data = $request->validate([
            'receipt_id' => ['required', 'integer', 'min:1'],
            'rejection_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $contract, $data): void {
            $current = ServiceContract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->status === ServiceContract::PENDING_REVIEW && $current->payment_folio === null, 409);
            $receipt = $current->receipts()->orderByDesc('attempt_number')->lockForUpdate()->firstOrFail();
            abort_unless($receipt->id === (int) $data['receipt_id'] && $receipt->review_status === PaymentReceipt::PENDING
                && $receipt->receipt_path === $current->receipt_path, 409);
            $receipt->update([
                'review_status' => PaymentReceipt::REJECTED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $data['rejection_reason'],
            ]);
            $current->update(['status' => ServiceContract::PAYMENT_REJECTED]);
        });

        return redirect()->route('admin.payments.show', $contract)->with('success', 'Comprobante rechazado. El cliente puede enviar uno nuevo.');
    }

    public function receipt(ServiceContract $contract, PaymentReceipt $receipt, Request $request)
    {
        abort_unless((int) $receipt->service_contract_id === (int) $contract->id, 404);
        abort_unless(Storage::disk('payment_receipts')->exists($receipt->receipt_path), 404);
        $headers = ['Content-Type' => $receipt->receipt_mime, 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => 'sandbox'];

        return $request->boolean('download')
            ? Storage::disk('payment_receipts')->download($receipt->receipt_path, $receipt->receipt_original_name, $headers)
            : Storage::disk('payment_receipts')->response($receipt->receipt_path, $receipt->receipt_original_name, $headers, 'inline');
    }
}
