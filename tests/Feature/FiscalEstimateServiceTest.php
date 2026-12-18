<?php

namespace Tests\Feature;

use App\Models\FiscalCapture;
use App\Models\FiscalEstimate;
use App\Models\User;
use App\Services\FiscalCaptureAccess;
use App\Services\FiscalEstimateService;
use App\Support\SimplifiedFiscalForm;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class FiscalEstimateServiceTest extends TestCase
{
    use UsesIsolatedDatabase;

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
    }

    private function capture(User $user, bool $ready = true, int $version = 2): FiscalCapture
    {
        $capture = $user->fiscalCaptures()->create([]);
        $capture->form_version = $version;
        $capture->status = $ready ? FiscalCapture::READY : FiscalCapture::DRAFT;
        $capture->save();
        $capture->employers()->create([
            'position' => 1, 'annual_gross_income' => '100000.00', 'isr_withheld' => '10000.00',
            'annual_bonus' => '3000.00', 'vacation_premium' => '1000.00',
        ]);
        foreach (SimplifiedFiscalForm::CATEGORIES as $category => $label) {
            $capture->deductions()->create(['category' => $category, 'amount' => '0.00']);
        }

        return $capture;
    }

    public function test_snapshot_is_idempotent_and_preserves_original_values_after_capture_changes(): void
    {
        $user = User::factory()->create();
        $capture = $this->capture($user);
        $service = app(FiscalEstimateService::class);
        $before = $capture->fresh(['employers', 'deductions'])->toArray();
        $first = $service->generate($user, $capture->id);
        $second = $service->generate($user, $capture->id);
        $this->assertTrue($first->is($second));
        $this->assertSame(1, FiscalEstimate::count());
        $this->assertSame('100000.00', $first->input_snapshot['employers'][0]['annual_gross_income']);
        $this->assertSame('2025.2-provisional', $first->calculation_version);
        $this->assertSame($before, $capture->fresh(['employers', 'deductions'])->toArray());
        $capture->employers()->first()->update(['annual_gross_income' => '120000.00']);
        $capture->status = FiscalCapture::DRAFT;
        $capture->save();
        $this->assertSame('100000.00', $service->findHistorical($user, $first->id)->input_snapshot['employers'][0]['annual_gross_income']);
        $this->assertSame('100000.00', $first->fresh()->input_snapshot['employers'][0]['annual_gross_income']);
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_updated_inputs_or_parameters_create_new_snapshot_without_changing_old_result(): void
    {
        $user = User::factory()->create();
        $capture = $this->capture($user);
        $service = app(FiscalEstimateService::class);
        $first = $service->generate($user, $capture->id);
        $capture->employers()->first()->update(['annual_gross_income' => '120000.00']);
        $second = $service->generate($user, $capture->id);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame('100000.00', $first->fresh()->input_snapshot['employers'][0]['annual_gross_income']);
        $this->assertSame('120000.00', $second->input_snapshot['employers'][0]['annual_gross_income']);
        config(['fiscal_years.2025.five_uma_annual' => '206367.36']);
        try {
            $service->generate($user, $capture->id);
            $this->fail('A changed parameter was silently reused under the same version.');
        } catch (LogicException) {
            $this->assertSame(2, FiscalEstimate::count());
        }
        config(['fiscal_years.2025.version' => '2025.2-test']);
        $third = $service->generate($user, $capture->id);
        $this->assertNotSame($second->id, $third->id);
        $this->assertSame(3, FiscalEstimate::count());
        $this->assertSame('2025.2-provisional', $first->fresh()->parameter_snapshot['version']);
    }

    public function test_owner_and_history_policy_are_separate_from_generation_access(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $capture = $this->capture($owner);
        $service = app(FiscalEstimateService::class);
        $estimate = $service->generate($owner, $capture->id);
        try {
            $service->generate($outsider, $capture->id);
            $this->fail('Another client generated an estimate.');
        } catch (ModelNotFoundException) {
            $this->assertSame(1, FiscalEstimate::count());
        }
        try {
            $service->findHistorical($outsider, $estimate->id);
            $this->fail('Another client opened history.');
        } catch (ModelNotFoundException) {
            $this->assertSame(1, FiscalEstimate::count());
        }
        $this->app->instance(FiscalCaptureAccess::class, new FiscalCaptureAccess);
        $this->assertTrue($service->findHistorical($owner, $estimate->id)->is($estimate));
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(FiscalEstimateService::class)->generate($owner, $capture->id);
    }

    public function test_draft_and_legacy_capture_cannot_be_estimated_and_history_is_immutable(): void
    {
        $user = User::factory()->create();
        $draft = $this->capture($user, false);
        $legacy = $this->capture($user, true, 1);
        $service = app(FiscalEstimateService::class);
        try {
            $service->generate($user, $draft->id);
            $this->fail('A draft was estimated.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('fiscal_estimates', 0);
        }
        try {
            $service->generate($user, $legacy->id);
            $this->fail('A legacy capture was reinterpreted.');
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
            $this->assertDatabaseCount('fiscal_estimates', 0);
        }
        $ready = $this->capture($user);
        $estimate = $service->generate($user, $ready->id);
        $this->expectException(LogicException::class);
        $estimate->update(['calculation_status' => 'changed']);
    }

    public function test_result_snapshot_keeps_decimal_strings_and_tax_parameters(): void
    {
        $user = User::factory()->create();
        $estimate = app(FiscalEstimateService::class)->generate($user, $this->capture($user)->id);
        $this->assertSame('113.14', $estimate->parameter_snapshot['uma_daily_2025']);
        $this->assertSame('206367.60', $estimate->parameter_snapshot['five_uma_annual']);
        $this->assertCount(11, $estimate->parameter_snapshot['annual_tariff']);
        $this->assertSame('100000.00', $estimate->result_snapshot['income']['gross']);
        $this->assertSame('requires_review', $estimate->calculation_status);
        $this->assertContains('employment_subsidy_unknown', array_column($estimate->warnings, 'code'));
        $this->assertSame(1, DB::table('fiscal_estimates')->count());
    }
}
