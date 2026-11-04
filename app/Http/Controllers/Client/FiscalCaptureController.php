<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\FiscalCapture;
use App\Services\FiscalCaptureService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;

class FiscalCaptureController extends Controller
{
    public function __construct(private FiscalCaptureService $service) {}

    public function index(Request $request)
    {
        $this->service->start($request->user());

        return response()->view('client.fiscal.index', [
            'captures' => $request->user()->fiscalCaptures()->latest('id')->paginate(10),
        ]);
    }

    public function create(Request $request)
    {
        $this->service->start($request->user());

        return app(SimplifiedFiscalCaptureController::class)->create($request);
    }

    public function edit(Request $request, int $capture, int $step)
    {
        abort_unless($step >= 1 && $step <= 6, 404);

        $model = $this->service->open($request->user(), $capture);
        if ($model->form_version === 2) {
            return redirect()->route($step === 6 ? 'fiscal-captures.simple.review' : 'fiscal-captures.simple.edit', $model->id);
        }

        return $this->form($model, $step);
    }

    public function store(Request $request)
    {
        return app(SimplifiedFiscalCaptureController::class)->store($request);
    }

    public function update(Request $request, int $capture, int $step)
    {
        return $this->persist($request, $capture, $step);
    }

    private function persist(Request $request, ?int $id, int $step)
    {
        $this->service->start($request->user());
        abort_unless($step >= 1 && $step <= 6 && is_string($request->input('intent')), 422);
        try {
            $capture = $this->service->save($request->user(), $id, $step, $request->input('intent'), $request->all());
        } catch (ValidationException $exception) {
            $capture = $id === null ? null : $this->service->open($request->user(), $id);

            // Render errors directly: fiscal amounts must not be flashed into the session.
            return $this->form($capture, $step, $request->all(), new MessageBag($exception->errors()), $exception->status);
        } catch (QueryException) {
            // Do not report the SQL exception or its bindings containing fiscal amounts.
            return response()->view('client.fiscal.unavailable', [], 503);
        }
        $next = match ($request->input('intent')) {
            'continue' => min(6, $step + 1),
            'previous' => max(1, $step - 1),
            default => $step,
        };

        return redirect()->route('fiscal-captures.edit', [$capture->id, $next])
            ->with('fiscal_message', $capture->status === 'ready' ? 'Captura lista. No se ha realizado ningún cálculo.' : 'Borrador guardado. Puedes continuar después.');
    }

    private function form(?FiscalCapture $capture, int $step, ?array $input = null, ?MessageBag $errors = null, int $status = 200)
    {
        return response()->view('client.fiscal.form', [
            'capture' => $capture, 'step' => $step,
            'data' => $input ?? ($capture ? $this->service->data($capture, $step) : []),
            'formErrors' => $errors ?? new MessageBag,
            'revision' => $capture ? $this->service->revision($capture) : null,
        ], $status);
    }
}
