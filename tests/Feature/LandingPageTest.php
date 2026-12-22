<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use UsesIsolatedDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateIsolatedDatabase();
        (require base_path('database/migrations/2026_12_21_000001_create_services_table.php'))->up();
        $this->seed(RoleSeeder::class);
        $this->seed(CatalogSeeder::class);
        $this->assertSame('sqlite', DB::connection()->getDriverName());
    }

    public function test_active_catalog_is_grouped_and_loaded_with_one_query(): void
    {
        DB::enableQueryLog();
        $response = $this->get('/')->assertOk();
        $queries = array_filter(DB::getQueryLog(), fn (array $query) => str_contains(strtolower($query['query']), 'from "services"'));
        $this->assertCount(1, $queries);
        $this->assertSame(8, substr_count($response->getContent(), 'class="landing-service-card"'));
        $this->assertSame(10, substr_count($response->getContent(), '+ IVA'));
        $response->assertSee('data-services-carousel', false)->assertSee('data-carousel-track', false)
            ->assertSee('data-carousel-previous', false)->assertSee('data-carousel-next', false);
        $this->assertSame(2, substr_count($response->getContent(), 'class="landing-package-card'));
        $response->assertSee('Calculadora fiscal preliminar para docentes')
            ->assertSee('Servicios contables individuales')->assertSee('Paquetes contables')
            ->assertSee('Declaración anual de personas físicas')
            ->assertSee('Descarga del resultado en PDF')
            ->assertSee('Validación profesional opcional incluida en el precio')
            ->assertSee('No incluye la preparación ni presentación de la declaración anual ante el SAT.')
            ->assertSee('Los precios señalados como provisionales')
            ->assertSee('Imagen ilustrativa provisional')
            ->assertSee('por factura (CFDI)');
    }

    public function test_admin_changes_appear_without_static_config_fallback(): void
    {
        $service = Service::where('code', 'fiscal_advice')->sole();
        $service->update(['name' => 'Asesoría personalizada de prueba', 'name_key' => Service::nameKey('Asesoría personalizada de prueba'), 'description' => 'Descripción actualizada desde administración.', 'base_price' => '485.25']);
        $package = Service::where('code', 'basic_package')->sole();
        $package->update(['description' => 'Paquete actualizado desde administración.', 'base_price' => '1200.00', 'included_services' => [['code' => 'fiscal_advice', 'label' => 'Asesoría de prueba', 'cadence' => 'Mensual']]]);
        config(['landing.services' => [['name' => 'Servicio estático obsoleto']]]);
        $this->get('/')->assertOk()->assertSee('Asesoría personalizada de prueba')
            ->assertSee('Descripción actualizada desde administración.')
            ->assertSee('$485.25 MXN por servicio + IVA')
            ->assertSee('Paquete actualizado desde administración.')
            ->assertSee('$1,200.00 MXN mensual + IVA')
            ->assertSee('Asesoría de prueba')
            ->assertSee('Mensual')
            ->assertDontSee('Servicio estático obsoleto');
    }

    public function test_inactive_publications_are_excluded_and_empty_catalog_has_a_message(): void
    {
        Service::where('code', 'annual_return')->update(['is_active' => false]);
        $this->get('/')->assertOk()->assertDontSee('Declaración anual de personas físicas');
        Service::query()->update(['is_active' => false]);
        config(['landing.services' => [['name' => 'Servicio estático obsoleto']]]);
        $this->get('/')->assertOk()->assertSee('No hay publicaciones activas en el catálogo')
            ->assertDontSee('Servicio estático obsoleto')
            ->assertDontSee('Contratar');
    }

    public function test_packages_show_breakdown_quote_and_only_future_contracting(): void
    {
        $this->get('/')->assertOk()->assertSee('$1,000.00 MXN mensual + IVA')
            ->assertSee('Duración propuesta: 30 días')
            ->assertSee('Retroalimentación mediante análisis financiero')
            ->assertSee('Cotización personalizada')
            ->assertSee('Solicitar cotización')
            ->assertSee('https://wa.me/529992393507?text=', false)
            ->assertSee('Contratación disponible próximamente')
            ->assertSee('Atención profesional por WhatsApp')
            ->assertSee('después de confirmar el pago')
            ->assertSee('disabled', false);
        $this->assertSame(5, count(Service::where('code', 'basic_package')->sole()->included_services));
        $this->assertSame(7, count(Service::where('code', 'intermediate_package')->sole()->included_services));
    }

    public function test_contact_institutional_content_and_panel_navigation_remain_available(): void
    {
        $this->get('/')->assertOk()->assertSee('999 239 3507')
            ->assertSee('En W&A Balance somos un despacho dedicado a brindar soluciones contables, fiscales y jurídicas', false)
            ->assertSee('Brindar servicios contables, fiscales y jurídicos de calidad')
            ->assertSee('Ser un despacho reconocido por su profesionalismo')
            ->assertSee('Contenido provisional')
            ->assertSee('images/wa-balance-logo.svg', false)
            ->assertSee('href="'.route('login').'"', false);
        foreach ([Role::CLIENTE, Role::ADMINISTRADOR] as $role) {
            $user = User::factory()->create(['role_id' => Role::where('name', $role)->sole()->id, 'email_verified_at' => now()]);
            $this->actingAs($user)->get('/')->assertOk()->assertSee('Mi panel')
                ->assertSee('href="'.route($role === Role::CLIENTE ? 'client.home' : 'admin.home').'"', false);
        }
    }
}
