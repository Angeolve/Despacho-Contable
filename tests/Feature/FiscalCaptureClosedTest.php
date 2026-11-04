<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FiscalCaptureAccess;
use App\Services\FiscalCaptureService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class FiscalCaptureClosedTest extends TestCase
{
    use UsesIsolatedDatabase;

    public function test_normal_application_has_no_capture_endpoints_and_calculator_remains_informational(): void
    {
        $this->migrateIsolatedDatabase();
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();
        $this->assertFalse(app(FiscalCaptureAccess::class)->allows($user));
        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsString('FiscalCaptureController', $route->getActionName());
            $this->assertStringNotContainsString('__tests', $route->uri());
        }
        $this->actingAs($user);
        foreach (['/__tests/fiscal-captures/create', '/cliente/capturas/create', '/cliente/calculadora/captura', '/capturas', '/capturas/nueva'] as $path) {
            $this->get($path.'?authorized=1&paid=1')->assertNotFound();
            $this->post($path, ['intent' => 'draft'])->assertNotFound();
        }
        $this->get('/cliente/calculadora')->assertOk()->assertSee('Próximamente')->assertDontSee('data-fiscal-form', false);
        $this->post('/cliente/calculadora', ['intent' => 'finalize'])->assertStatus(405);
        $this->assertDatabaseCount('fiscal_captures', 0);
        $this->expectException(AuthorizationException::class);
        app(FiscalCaptureService::class)->save($user, null, 1, 'draft', []);
    }
}
