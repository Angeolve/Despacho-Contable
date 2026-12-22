<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ServiceCatalogRequest;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ServiceCatalogController extends Controller
{
    public function index(Request $request): View
    {
        if (! Schema::hasTable('services')) {
            return view('admin.services.unavailable');
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'type' => ['nullable', 'in:individual,package'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);
        $term = trim($filters['q'] ?? '');
        $services = Service::query()
            ->when($term !== '', fn ($query) => $query->where('name', 'like', '%'.$term.'%'))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('publication_type', $type))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('publication_type')->orderBy('name')->paginate(12)->withQueryString();

        return view('admin.services.index', compact('services', 'term', 'filters'));
    }

    public function create(): View
    {
        $this->requireTable();

        return view('admin.services.form', ['service' => null, 'individuals' => $this->individuals()]);
    }

    public function store(ServiceCatalogRequest $request): RedirectResponse
    {
        $this->requireTable();
        $service = new Service($request->catalogData());
        $service->code = 'custom_'.strtolower((string) Str::ulid());
        $service->is_active = true;
        $service->save();

        return redirect()->route('admin.services.show', $service->id)->with('success', 'Publicación creada correctamente.');
    }

    public function show(int $service): View
    {
        $this->requireTable();

        return view('admin.services.show', ['service' => Service::findOrFail($service)]);
    }

    public function edit(int $service): View
    {
        $this->requireTable();

        return view('admin.services.form', ['service' => Service::findOrFail($service), 'individuals' => $this->individuals()]);
    }

    public function update(ServiceCatalogRequest $request, int $service): RedirectResponse
    {
        $this->requireTable();
        $record = Service::findOrFail($service);
        $record->update($request->catalogData());

        return redirect()->route('admin.services.show', $record->id)->with('success', 'Publicación actualizada correctamente.');
    }

    public function state(Request $request, int $service): RedirectResponse
    {
        $this->requireTable();
        $values = $request->validate(['active' => ['required', 'boolean']]);
        $record = Service::findOrFail($service);
        $record->update(['is_active' => (bool) $values['active']]);

        return back()->with('success', $record->is_active ? 'Publicación activada.' : 'Publicación desactivada.');
    }

    private function individuals()
    {
        return Service::where('publication_type', Service::INDIVIDUAL)->orderBy('name')->get(['code', 'name', 'is_active']);
    }

    private function requireTable(): void
    {
        abort_unless(Schema::hasTable('services'), 503, 'El catálogo administrativo está pendiente de instalación.');
    }
}
