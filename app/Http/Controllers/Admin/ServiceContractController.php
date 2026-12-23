<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ServiceContractController extends Controller
{
    public function index(Request $request): View
    {
        if (! Schema::hasTable('service_contracts')) {
            return view('admin.coming-soon', [
                'title' => 'Contrataciones', 'icon' => 'contracts',
                'description' => 'Aquí podrás consultar las contrataciones cuando se habilite el proceso.',
            ]);
        }
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:pending_payment,pending_review,payment_confirmed,payment_rejected,cancelled'],
        ]);
        $term = trim($filters['q'] ?? '');
        $contracts = ServiceContract::query()->with('user')
            ->when($term !== '', function ($query) use ($term) {
                $query->where(function ($nested) use ($term) {
                    $nested->where('internal_reference', 'like', '%'.$term.'%')
                        ->orWhere('service_snapshot', 'like', '%'.$term.'%')
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%')
                            ->orWhere('email', 'like', '%'.$term.'%'));
                });
            })
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest()->paginate(12)->withQueryString();

        return view('admin.contracts.index', compact('contracts', 'term', 'filters'));
    }

    public function show(ServiceContract $contract): View
    {
        $contract->load('user');

        return view('admin.contracts.show', compact('contract'));
    }

    public function receipt(ServiceContract $contract)
    {
        abort_unless($contract->receipt_path && Storage::disk('payment_receipts')->exists($contract->receipt_path), 404);

        return Storage::disk('payment_receipts')->download($contract->receipt_path, $contract->receipt_original_name, [
            'Content-Type' => $contract->receipt_mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
