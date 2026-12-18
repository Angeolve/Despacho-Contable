<?php

namespace Tests\Feature;

use App\Models\FiscalEstimate;
use App\Models\Role;
use App\Models\User;
use App\Services\FiscalCaptureAccess;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class FiscalLocalIntegrationTest extends TestCase
{
    use UsesIsolatedDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateIsolatedDatabase();
        (require database_path('migrations/2026_12_14_000001_create_fiscal_estimates_table.php'))->up();
        $this->seed(RoleSeeder::class);
        $this->app->detectEnvironment(fn () => 'local');
        Route::middleware(['web', 'auth', 'auth.session', 'cache.headers:no_store;private', 'verified', 'role:cliente'])
            ->group(fn () => require base_path('routes/fiscal-client.php'));
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }

    public function test_only_selected_local_client_can_use_reused_capture_result_history_and_pdf_routes(): void
    {
        $selected = User::factory()->create();
        $other = User::factory()->create();
        config(['fiscal.local_test_enabled' => true, 'fiscal.local_test_client_id' => (string) $selected->id]);
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        $this->get('/capturas')->assertRedirect('/login');
        $this->actingAs($other)->get('/capturas')->assertForbidden();
        $this->get('/capturas?client_id='.$selected->id)->assertForbidden();
        $this->get('/cliente/calculadora')->assertForbidden();
        $this->actingAs($selected)->get('/cliente/calculadora')->assertRedirect(route('fiscal-captures.index'));
        $this->get('/capturas/nueva')->assertOk()->assertSee('fiscal-limits-guide');
        $this->post('/capturas', ['intent' => 'draft'])->assertStatus(419);
        $this->withSession(['_token' => 'stage3d-local-csrf-token']);
        $this->post('/capturas', [
            '_token' => 'stage3d-local-csrf-token',
            'intent' => 'draft',
            'employers' => [[
                'annual_gross_income' => ' $ 100,000.00 ', 'isr_withheld' => '10,000.00',
                'annual_bonus' => '', 'vacation_premium' => '',
            ]],
            'deductions' => [],
        ])->assertRedirect();
        $capture = $selected->fiscalCaptures()->sole();
        $this->assertSame('100000.00', $capture->employers()->sole()->annual_gross_income);
        $review = $this->get(route('fiscal-captures.simple.review', $capture->id))->assertOk();
        preg_match('/name="revision" value="([^"]+)"/', $review->getContent(), $revision);
        preg_match('/name="review_token" value="([^"]+)"/', $review->getContent(), $reviewToken);
        $this->post(route('fiscal-captures.simple.update', $capture->id), [
            '_token' => 'stage3d-local-csrf-token',
            'intent' => 'finalize', 'revision' => $revision[1], 'review_token' => $reviewToken[1],
        ])->assertRedirect();
        $this->post(route('fiscal-captures.estimates.store', $capture->id), ['_token' => 'stage3d-local-csrf-token'])->assertRedirect();
        $estimate = FiscalEstimate::sole();
        $this->assertSame('2025.2-provisional', $estimate->calculation_version);
        $this->get('/cliente/resultados')->assertOk()->assertSee('Estimación #'.$estimate->id);
        $this->get(route('fiscal-estimates.show', $estimate->id))->assertOk()->assertSee('2,925.18');
        $this->get(route('fiscal-estimates.pdf', $estimate->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post(route('fiscal-captures.estimates.store', $capture->id), ['_token' => 'stage3d-local-csrf-token'])->assertRedirect(route('fiscal-estimates.show', $estimate->id));
        $this->assertSame(1, FiscalEstimate::count());

        $this->actingAs($other)->get('/cliente/resultados')->assertForbidden();
        $this->get(route('fiscal-captures.simple.edit', $capture->id))->assertForbidden();
        $this->get(route('fiscal-estimates.show', $estimate->id))->assertForbidden();
        $this->get(route('fiscal-estimates.pdf', $estimate->id))->assertForbidden();
        $this->assertSame(1, FiscalEstimate::count());
    }

    public function test_gate_rejects_disabled_invalid_and_nonlocal_configuration(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        config(['fiscal.local_test_enabled' => false, 'fiscal.local_test_client_id' => (string) $user->id]);
        $this->get('/capturas')->assertForbidden();
        config(['fiscal.local_test_enabled' => true, 'fiscal.local_test_client_id' => '1e3']);
        $this->assertFalse(app(FiscalCaptureAccess::class)->allows($user));
        $this->get('/capturas')->assertForbidden();
        config(['fiscal.local_test_client_id' => (string) $user->id]);
        $this->get('/capturas')->assertOk();
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertFalse(app(FiscalCaptureAccess::class)->allows($user));
        $this->get('/capturas')->assertForbidden();
    }

    public function test_unverified_client_and_administrator_cannot_use_local_routes(): void
    {
        $client = User::factory()->unverified()->create();
        $admin = User::factory()->create();
        $admin->role()->associate(Role::where('name', Role::ADMINISTRADOR)->sole());
        $admin->save();
        config(['fiscal.local_test_enabled' => true, 'fiscal.local_test_client_id' => (string) $client->id]);
        $this->actingAs($client)->get('/capturas')->assertRedirect(route('verification.notice'));
        config(['fiscal.local_test_client_id' => (string) $admin->id]);
        $this->actingAs($admin)->get('/capturas')->assertForbidden();
    }
}
