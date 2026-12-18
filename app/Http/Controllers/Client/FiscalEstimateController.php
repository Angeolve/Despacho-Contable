<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\FiscalEstimate;
use App\Services\FiscalEstimateService;
use App\Support\FiscalEstimateDisplay;
use App\Support\FiscalEstimateNotice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class FiscalEstimateController extends Controller
{
    public function __construct(private FiscalEstimateService $service) {}

    public function index(Request $request)
    {
        $estimates = FiscalEstimate::query()
            ->whereHas('fiscalCapture', fn ($query) => $query->where('user_id', $request->user()->id))
            ->orderByDesc('generated_at')->orderByDesc('id')->paginate(10);

        return response()->view('client.fiscal.results-index', compact('estimates'));
    }

    public function store(Request $request, int $capture)
    {
        $estimate = $this->service->generate($request->user(), $capture);

        return redirect()->route('fiscal-estimates.show', $estimate->id);
    }

    public function show(Request $request, int $estimate)
    {
        $record = $this->service->findHistorical($request->user(), $estimate);

        return response()->view('client.fiscal.result', $this->viewData($record));
    }

    public function pdf(Request $request, int $estimate)
    {
        $record = $this->service->findHistorical($request->user(), $estimate);
        $data = $this->viewData($record);
        $data['logoData'] = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wa-balance-logo-pdf.png')));
        $pdf = Pdf::loadView('client.fiscal.pdf', $data)
            ->setPaper('letter')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isPhpEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('WABalance-estimacion-'.$record->id.'.pdf')
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    private function viewData(FiscalEstimate $record): array
    {
        $result = $record->result_snapshot;
        $parameters = $record->parameter_snapshot;

        return [
            'estimate' => $record,
            'result' => $result,
            'income' => $result['income'],
            'deductions' => $result['deductions'],
            'tax' => $result['tax'],
            'balance' => $result['balance'],
            'parameters' => $parameters,
            'totalExempt' => FiscalEstimateDisplay::totalExempt($result['income']),
            'balanceLabel' => FiscalEstimateDisplay::balanceLabel($result['balance']['scenario_kind']),
            'taxpayerName' => $record->input_snapshot['taxpayer_name'] ?? 'Nombre no disponible en la instantánea',
            'generalNotice' => FiscalEstimateNotice::GENERAL,
            'displayWarnings' => FiscalEstimateNotice::specific($record->warnings),
        ];
    }
}
