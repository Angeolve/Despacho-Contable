<?php

namespace Tests\Feature;

use App\Http\Controllers\Client\FiscalEstimateController;
use App\Models\FiscalCapture;
use App\Models\FiscalEstimate;
use App\Models\User;
use App\Services\FiscalCaptureAccess;
use App\Support\FiscalEstimateDisplay;
use App\Support\SimplifiedFiscalForm;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\RegistersFiscalCaptureRoutes;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class FiscalEstimatePresentationTest extends TestCase
{
    use RegistersFiscalCaptureRoutes, UsesIsolatedDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateIsolatedDatabase();
        (require database_path('migrations/2026_12_14_000001_create_fiscal_estimates_table.php'))->up();
        $this->seed(RoleSeeder::class);
        $this->app->instance(FiscalCaptureAccess::class, new class extends FiscalCaptureAccess
        {
            public function allows(User $user): bool
            {
                return true;
            }
        });
        $this->registerFiscalCaptureRoutes();
        Route::middleware(['web', 'auth', 'auth.session', 'verified', 'role:cliente', 'cache.headers:no_store;private'])
            ->group(function (): void {
                Route::post('/__tests/captures/{capture}/estimates', [FiscalEstimateController::class, 'store'])
                    ->whereNumber('capture')->name('fiscal-captures.estimates.store');
                Route::get('/__tests/estimates/{estimate}', [FiscalEstimateController::class, 'show'])
                    ->whereNumber('estimate')->name('fiscal-estimates.show');
                Route::get('/__tests/estimates/{estimate}/pdf', [FiscalEstimateController::class, 'pdf'])
                    ->whereNumber('estimate')->name('fiscal-estimates.pdf');
                Route::get('/__tests/results', [FiscalEstimateController::class, 'index'])->name('tests.fiscal-results.index');
            });
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }

    private function login(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user;
    }

    private function input(array $employers, array $deductions = []): array
    {
        return [
            'employers' => $employers,
            'deductions' => array_replace(array_fill_keys(array_keys(SimplifiedFiscalForm::CATEGORIES), '0.00'), $deductions),
        ];
    }

    private function readyCapture(User $user, array $employers, array $deductions = []): FiscalCapture
    {
        $capture = $user->fiscalCaptures()->create([]);
        $capture->form_version = 2;
        $capture->status = FiscalCapture::READY;
        $capture->save();
        foreach ($employers as $index => $employer) {
            $capture->employers()->create(['position' => $index + 1, ...$employer]);
        }
        foreach ($this->input([], $deductions)['deductions'] as $category => $amount) {
            $capture->deductions()->create(compact('category', 'amount'));
        }

        return $capture;
    }

    private function employer(string $gross, string $withheld, string $bonus = '0.00', string $vacation = '0.00'): array
    {
        return ['annual_gross_income' => $gross, 'isr_withheld' => $withheld,
            'annual_bonus' => $bonus, 'vacation_premium' => $vacation];
    }

    private function pdfPageOperators(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
        $pages = '';
        foreach ($streams[1] as $stream) {
            $decoded = @gzuncompress($stream);
            if ($decoded !== false && str_contains($decoded, 'BT ')) {
                // DomPDF emits page text as UTF-16BE string operands in compressed page streams.
                $pages .= str_replace("\0", '', $decoded);
            }
        }

        return $pages;
    }

    public function test_reviewed_form_generates_live_result_and_downloads_snapshot_pdf(): void
    {
        $user = $this->login();
        $form = $this->get(route('fiscal-captures.create'))->assertOk();
        $form->assertSee('<details class="fiscal-limits-guide">', false)
            ->assertSee('206,367.60')->assertSee('Colegiaturas');

        $this->post(route('fiscal-captures.store'), [
            ...$this->input([
                $this->employer('300000.00', '40000.00', '10000.00', '3000.00'),
                $this->employer('200000.00', '40000.00', '10000.00', '3000.00'),
            ]), 'intent' => 'review',
        ])->assertRedirect();
        $capture = $user->fiscalCaptures()->firstOrFail();
        $review = $this->get(route('fiscal-captures.simple.review', $capture->id))
            ->assertOk()->assertSee('Finalizar captura');
        preg_match('/name="revision" value="([^"]+)"/', $review->getContent(), $revision);
        preg_match('/name="review_token" value="([^"]+)"/', $review->getContent(), $reviewToken);
        $this->post(route('fiscal-captures.simple.update', $capture->id), [
            'intent' => 'finalize',
            'revision' => $revision[1],
            'review_token' => $reviewToken[1],
        ])->assertRedirect(route('fiscal-captures.simple.review', $capture->id));
        $this->get(route('fiscal-captures.simple.review', $capture->id))
            ->assertOk()->assertSee('Generar estimación preliminar');

        $this->post(route('fiscal-captures.estimates.store', $capture->id))->assertRedirect();
        $estimate = FiscalEstimate::sole();
        $this->assertSame('500000.00', $estimate->result_snapshot['income']['gross']);
        $this->assertSame('88290.05', $estimate->result_snapshot['tax']['annual_tax']);
        $this->assertSame('8290.05', $estimate->result_snapshot['balance']['scenario_amount']);
        $this->assertSame(trim($user->name.' '.$user->last_name), $estimate->input_snapshot['taxpayer_name']);
        $page = $this->get(route('fiscal-estimates.show', $estimate->id))->assertOk()
            ->assertSee('8,290.05')->assertSee('88,290.05')->assertSee('500,000.00')
            ->assertSee('Descargar estimación en PDF')->assertSee('Solicitar validación del contador')
            ->assertSee('Próximamente')->assertSee($estimate->parameter_snapshot['source'])
            ->assertSee('Esta estimación se realiza con base en la información proporcionada')
            ->assertSee('exención de aguinaldo y prima vacacional requieren revisar las nóminas');
        $this->assertSame(1, substr_count($page->getContent(), 'class="is-applied" aria-current="true"'));
        preg_match('/<table class="estimate-tax-table">.*?<tbody>(.*?)<\/tbody>/s', $page->getContent(), $tariffTable);
        $this->assertSame(11, preg_match_all('/<tr\b/', $tariffTable[1]));

        $this->post(route('fiscal-captures.estimates.store', $capture->id))->assertRedirect(route('fiscal-estimates.show', $estimate->id));
        $this->assertSame(1, FiscalEstimate::count());
        $pdf = $this->get(route('fiscal-estimates.pdf', $estimate->id))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('WABalance-estimacion-'.$estimate->id.'.pdf', $pdf->headers->get('Content-Disposition'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
    }

    public function test_copied_money_and_blank_fields_survive_draft_review_estimate_and_pdf(): void
    {
        $user = $this->login();
        $this->post(route('fiscal-captures.store'), [
            'intent' => 'draft',
            'employers' => [[
                'annual_gross_income' => ' $ 3,400.50 ', 'isr_withheld' => '.50',
                'annual_bonus' => '', 'vacation_premium' => '',
            ]],
            'deductions' => array_replace(array_fill_keys(array_keys(SimplifiedFiscalForm::CATEGORIES), ''), ['medical' => '1,250.00']),
        ])->assertRedirect();
        $capture = $user->fiscalCaptures()->firstOrFail();
        $this->assertSame('3400.50', $capture->employers()->sole()->annual_gross_income);
        $this->assertSame('0.50', $capture->employers()->sole()->isr_withheld);
        $this->assertSame('0.00', $capture->employers()->sole()->annual_bonus);
        $this->assertSame('0.00', $capture->deductions()->where('category', 'tuition')->sole()->amount);
        $this->get(route('fiscal-captures.simple.edit', $capture->id))->assertOk()->assertSee('value="3400.50"', false);
        $review = $this->get(route('fiscal-captures.simple.review', $capture->id))->assertOk()
            ->assertSee('$3,400.50 MXN')->assertSee('$0.00 MXN');
        preg_match('/name="revision" value="([^"]+)"/', $review->getContent(), $revision);
        preg_match('/name="review_token" value="([^"]+)"/', $review->getContent(), $reviewToken);
        $this->post(route('fiscal-captures.simple.update', $capture->id), [
            'intent' => 'finalize', 'revision' => $revision[1], 'review_token' => $reviewToken[1],
        ])->assertRedirect();
        $this->post(route('fiscal-captures.estimates.store', $capture->id))->assertRedirect();
        $estimate = $capture->estimates()->sole();
        $this->assertSame('3400.50', $estimate->input_snapshot['employers'][0]['annual_gross_income']);
        $this->assertSame('0.00', $estimate->input_snapshot['deductions']['tuition']);
        $this->get(route('fiscal-estimates.show', $estimate->id))->assertOk()
            ->assertSee('$3,400.50 MXN')->assertSee('Resultado de tu estimación preliminar');
        $pdf = $this->get(route('fiscal-estimates.pdf', $estimate->id))->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_2025_deduction_case_has_matching_screen_snapshot_and_downloadable_pdf(): void
    {
        $user = $this->login();
        $capture = $this->readyCapture($user,
            [$this->employer('510619.00', '82260.00', '3394.00', '1697.00')],
            ['medical' => '17963.00', 'medical_insurance' => '28776.00', 'tuition' => '32800.00']
        );
        $this->post(route('fiscal-captures.estimates.store', $capture->id))->assertRedirect();
        $estimate = $capture->estimates()->sole();
        $this->assertSame('2025.2-provisional', $estimate->calculation_version);
        $this->assertSame('79539.00', $estimate->result_snapshot['deductions']['considered_scenario']);
        $this->assertSame('425989.00', $estimate->result_snapshot['tax']['base']);
        $this->assertSame('72080.14', $estimate->result_snapshot['tax']['annual_tax']);
        $this->assertSame('10179.86', $estimate->result_snapshot['balance']['scenario_amount']);
        $this->get(route('fiscal-estimates.show', $estimate->id))->assertOk()
            ->assertSee('$79,539.00')->assertSee('$425,989.00')
            ->assertSee('$72,080.14')->assertSee('$10,179.86');
        $pdf = $this->get(route('fiscal-estimates.pdf', $estimate->id))->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $pdfText = $this->pdfPageOperators($pdf->getContent());
        foreach (['$79,539.00', '$425,989.00', '$72,080.14', '$10,179.86'] as $amount) {
            $this->assertStringContainsString($amount, $pdfText);
        }
        $this->assertSame('79539.00', $estimate->fresh()->result_snapshot['deductions']['considered_scenario']);
    }

    public function test_favor_zero_and_donation_scenario_remain_numeric_and_neutral_when_needed(): void
    {
        $user = $this->login();
        foreach ([
            ['withheld' => '10000.00', 'kind' => 'favor', 'amount' => '2,925.18', 'tone' => 'favor'],
            ['withheld' => '7074.82', 'kind' => 'sin_diferencia', 'amount' => '0.00', 'tone' => 'sin_diferencia'],
            ['withheld' => '0.00', 'kind' => 'cargo', 'amount' => '7,074.82', 'tone' => 'cargo'],
        ] as $case) {
            $capture = $this->readyCapture($user, [$this->employer('100000.00', $case['withheld'])]);
            $this->post(route('fiscal-captures.estimates.store', $capture->id))->assertRedirect();
            $estimate = $capture->estimates()->sole();
            $this->assertSame($case['kind'], $estimate->result_snapshot['balance']['scenario_kind']);
            $this->get(route('fiscal-estimates.show', $estimate->id))->assertOk()
                ->assertSee($case['amount'])->assertSee('estimate-hero-'.$case['tone']);
        }
        $donation = $this->readyCapture($user, [$this->employer('300000.00', '0.00')], ['donations' => '5000.00']);
        $this->post(route('fiscal-captures.estimates.store', $donation->id))->assertRedirect();
        $estimate = $donation->estimates()->sole();
        $this->assertSame('5000.00', $estimate->result_snapshot['deductions']['categories']['donations']['considered']);
        $this->assertSame('0.00', $estimate->result_snapshot['deductions']['pending_review_total']);
        $this->get(route('fiscal-estimates.show', $estimate->id))->assertOk()
            ->assertSee('Resultado de tu estimación preliminar')->assertSee('5,000.00')
            ->assertSee('estimate-hero-cargo')->assertSee('requisitos y límites');
    }

    public function test_review_sensitive_result_keeps_a_numeric_balance_on_screen_and_pdf(): void
    {
        $user = $this->login();
        $capture = $this->readyCapture($user, [$this->employer('400000.00', '50000.00')], [
            'medical' => '60000.00', 'funeral' => '50000.00', 'donations' => '9000.00',
            'retirement' => '50000.00', 'tuition' => '15000.00', 'medical_insurance' => '60000.00',
        ]);
        $this->post(route('fiscal-captures.estimates.store', $capture->id))->assertRedirect();
        $estimate = $capture->estimates()->sole();
        $this->assertSame('requires_review', $estimate->calculation_status);
        $amount = FiscalEstimateDisplay::money($estimate->result_snapshot['balance']['scenario_amount']);
        $this->get(route('fiscal-estimates.show', $estimate->id))->assertOk()
            ->assertSee($amount)->assertSee('requiere revisión')
            ->assertSee('Deducciones consideradas en la estimación');
        $pdf = $this->get(route('fiscal-estimates.pdf', $estimate->id))->assertOk();
        $this->assertStringContainsString($amount, $this->pdfPageOperators($pdf->getContent()));
    }

    public function test_history_and_pdf_reject_another_user_and_preserve_old_values(): void
    {
        $owner = $this->login();
        $capture = $this->readyCapture($owner, [$this->employer('100000.00', '0.00')]);
        $this->post(route('fiscal-captures.estimates.store', $capture->id))->assertRedirect();
        $estimate = $capture->estimates()->sole();
        $capture->employers()->first()->update(['annual_gross_income' => '200000.00']);
        $this->get(route('fiscal-estimates.show', $estimate->id))->assertOk()->assertSee('100,000.00')->assertDontSee('200,000.00');
        $this->get(route('tests.fiscal-results.index'))->assertOk()->assertSee('Estimación #'.$estimate->id);

        $other = User::factory()->create();
        $this->actingAs($other);
        $this->get(route('fiscal-estimates.show', $estimate->id))->assertNotFound();
        $this->get(route('fiscal-estimates.pdf', $estimate->id))->assertNotFound();
        $this->post(route('fiscal-captures.estimates.store', $capture->id))->assertNotFound();
        $this->get(route('tests.fiscal-results.index'))->assertOk()->assertDontSee('Estimación #'.$estimate->id);
    }

    public function test_zero_base_highlights_no_tariff_row_and_draft_does_not_generate(): void
    {
        $user = $this->login();
        $draft = $user->fiscalCaptures()->create([]);
        $draft->form_version = 2;
        $draft->save();
        $this->post(route('fiscal-captures.estimates.store', $draft->id))->assertSessionHasErrors('capture');
        $this->assertSame(0, FiscalEstimate::count());
        $zero = $this->readyCapture($user, [$this->employer('0.00', '0.00')]);
        $this->post(route('fiscal-captures.estimates.store', $zero->id))->assertRedirect();
        $estimate = $zero->estimates()->sole();
        $page = $this->get(route('fiscal-estimates.show', $estimate->id))->assertOk()
            ->assertSee('La base gravable es cero; no se aplica un rango.');
        $this->assertSame(0, substr_count($page->getContent(), 'class="is-applied" aria-current="true"'));
    }
}
