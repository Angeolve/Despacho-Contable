<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\FiscalCapture;
use App\Services\FiscalCaptureService;
use App\Services\SimplifiedFiscalCaptureService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SimplifiedFiscalCaptureController extends Controller
{
    public function __construct(private FiscalCaptureService $access, private SimplifiedFiscalCaptureService $service) {}

    public function create(Request $request)
    {
        $this->access->start($request->user());

        return $this->form(null);
    }

    public function edit(Request $request, int $capture)
    {
        return $this->form($this->open($request, $capture));
    }

    public function review(Request $request, int $capture)
    {
        return $this->form($this->open($request, $capture), review: true);
    }

    public function store(Request $request)
    {
        return $this->persist($request, null);
    }

    public function update(Request $request, int $capture)
    {
        return $this->persist($request, $capture);
    }

    private function open(Request $request, int $id): FiscalCapture
    {
        $capture = $this->access->open($request->user(), $id);
        abort_unless($capture->form_version === 2, 404);

        return $capture;
    }

    private function persist(Request $request, ?int $id)
    {
        $this->access->start($request->user());
        abort_unless(is_string($request->input('intent')), 422);
        try {
            $capture = $this->service->save($request->user(), $id, $request->input('intent'), $request->all());
        } catch (ValidationException $exception) {
            $capture = $id === null ? null : $this->open($request, $id);
            $review = $capture !== null && $request->input('intent') === 'finalize';

            return $this->form($capture, $review || $exception->status === 409 ? null : $request->all(), new MessageBag($exception->errors()), $exception->status, $review);
        } catch (QueryException) {
            return response()->view('client.fiscal.unavailable', [], 503);
        }

        return redirect()->route($request->input('intent') === 'draft' ? 'fiscal-captures.simple.edit' : 'fiscal-captures.simple.review', $capture->id)
            ->with('fiscal_message', $capture->status === FiscalCapture::READY ? 'Captura lista para estimar. Revisa los importes antes de continuar.' : 'Borrador guardado. Puedes continuar después.');
    }

    private function form(?FiscalCapture $capture, ?array $input = null, ?MessageBag $errors = null, int $status = 200, bool $review = false)
    {
        $estimateAvailable = Route::has('fiscal-captures.estimates.store') && Schema::hasTable('fiscal_estimates');

        return response()->view($review ? 'client.fiscal.simple-review' : 'client.fiscal.simple-form', [
            'capture' => $capture,
            'data' => $input ?? ($capture ? $this->service->data($capture) : ['employers' => [[]], 'deductions' => []]),
            'formErrors' => $errors ?? new MessageBag,
            'revision' => $capture ? $this->access->revision($capture) : null,
            'reviewToken' => $capture && $review ? $this->service->reviewToken($capture) : null,
            'estimateAvailable' => $estimateAvailable,
            'latestEstimate' => $capture && $review && $estimateAvailable ? $capture->estimates()->latest('id')->first() : null,
        ], $status);
    }
}
