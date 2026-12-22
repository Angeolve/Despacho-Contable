<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class AdminServiceCatalogTest extends TestCase
{
    use UsesIsolatedDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateIsolatedDatabase();
        (require base_path('database/migrations/2026_12_21_000001_create_services_table.php'))->up();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->seed(RoleSeeder::class);
        $this->seed(CatalogSeeder::class);
    }

    private function admin(bool $verified = true, string $role = Role::ADMINISTRADOR): User
    {
        return User::factory()->create([
            'role_id' => Role::where('name', $role)->sole()->id,
            'email_verified_at' => $verified ? now() : null,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Revisión contable de prueba',
            'description' => 'Revisión individual de documentación contable ficticia.',
            'publication_type' => 'individual', 'attention_mode' => 'professional',
            'price_type' => 'fixed', 'base_price' => '$1,250.50',
            'price_unit' => 'service', 'duration_days' => '',
        ], $overrides);
    }

    public function test_seed_loads_eleven_publications_and_never_overwrites_admin_changes(): void
    {
        $this->assertDatabaseCount('services', 11);
        $this->assertSame(9, Service::where('publication_type', 'individual')->count());
        $this->assertSame(2, Service::where('publication_type', 'package')->count());
        $this->assertSame(1, Service::where('attention_mode', 'automated')->count());
        $calculator = Service::where('code', Service::TAX_CALCULATOR)->sole();
        $this->assertSame('500.00', $calculator->base_price);
        $this->assertSame('1000.00', Service::where('code', 'basic_package')->sole()->base_price);
        $this->assertSame('$1,000.00 MXN mensual + IVA', Service::where('code', 'basic_package')->sole()->priceLabel());
        $this->assertSame(30, Service::where('code', 'basic_package')->sole()->duration_days);
        $this->assertSame(5, count(Service::where('code', 'basic_package')->sole()->included_services));
        $this->assertNull(Service::where('code', 'intermediate_package')->sole()->base_price);
        $this->assertSame(7, count(Service::where('code', 'intermediate_package')->sole()->included_services));
        $this->assertSame('$150.00 MXN por factura (CFDI) + IVA', Service::where('code', 'electronic_invoicing')->sole()->priceLabel());
        $calculator->update(['name' => 'Calculadora editada', 'name_key' => Service::nameKey('Calculadora editada'), 'base_price' => '550.00']);
        $this->seed(CatalogSeeder::class);
        $this->assertDatabaseCount('services', 11);
        $this->assertSame('Calculadora editada', $calculator->fresh()->name);
        $this->assertSame('550.00', $calculator->fresh()->base_price);
    }

    public function test_search_filters_and_full_package_detail(): void
    {
        $this->actingAs($this->admin());
        $catalog = $this->get('/administrador/servicios')->assertOk();
        $this->assertSame(10, substr_count($catalog->getContent(), '+ IVA'));
        $this->get('/administrador/servicios?q=Facturación')->assertOk()->assertSee('Facturación electrónica')->assertDontSee('Paquete Básico');
        $this->get('/administrador/servicios?type=package')->assertOk()->assertSee('Paquete Básico')->assertSee('Paquete Intermedio')->assertDontSee('Declaración anual de personas físicas');
        $this->get('/administrador/servicios?status=inactive')->assertOk()->assertSee('No hay coincidencias');
        $this->get('/administrador/servicios?q=zz-sin-resultados')->assertOk()->assertSee('No hay coincidencias');
        $package = Service::where('code', 'basic_package')->sole();
        $this->get(route('admin.services.show', $package))->assertOk()
            ->assertSee('Retroalimentación mediante análisis financiero')
            ->assertSee('Bimestral')->assertSee('+ IVA')->assertSee('30 días')
            ->assertSee('Volver al catálogo')->assertSee('Editar publicación')
            ->assertSee('data-catalog-modal', false)->assertSee('data-catalog-confirm', false);
    }

    public function test_empty_catalog_has_a_clear_message(): void
    {
        DB::table('services')->delete(); // Only the isolated in-memory SQLite connection.
        $this->actingAs($this->admin())->get(route('admin.services'))->assertOk()
            ->assertSee('El catálogo está vacío')->assertSee('Crear publicación');
    }

    public function test_admin_creates_and_edits_individual_without_changing_code(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('admin.services.create'))->assertOk()->assertSee('Crear publicación');
        $this->post(route('admin.services.store'), $this->payload())->assertRedirect();
        $service = Service::where('name_key', Service::nameKey('Revisión contable de prueba'))->sole();
        $this->assertStringStartsWith('custom_', $service->code);
        $this->assertSame('1250.50', $service->base_price);
        $this->assertTrue($service->price_provisional);
        $this->assertSame('plus_iva', $service->tax_display);
        $this->get(route('admin.services.edit', $service))->assertOk()->assertSee($service->name);
        $this->put(route('admin.services.update', $service), $this->payload(['name' => 'Revisión contable editada', 'base_price' => '1,500.25', 'code' => Service::TAX_CALCULATOR]))->assertRedirect();
        $this->assertSame('1500.25', $service->fresh()->base_price);
        $this->assertSame('plus_iva', $service->fresh()->tax_display);
        $this->assertSame('Revisión contable editada', $service->fresh()->name);
        $this->assertStringStartsWith('custom_', $service->fresh()->code);
    }

    public function test_admin_creates_quote_package_and_edits_its_breakdown(): void
    {
        $this->actingAs($this->admin());
        $payload = $this->payload([
            'name' => 'Paquete de prueba', 'publication_type' => 'package',
            'price_type' => 'quote', 'base_price' => '', 'price_unit' => '',
            'included_codes' => ['fiscal_advice', 'financial_analysis'],
            'labels' => ['fiscal_advice' => 'Asesoría a medida', 'financial_analysis' => 'Análisis bimestral'],
            'cadences' => ['financial_analysis' => 'Bimestral'], 'duration_days' => '',
        ]);
        $this->post(route('admin.services.store'), $payload)->assertRedirect();
        $package = Service::where('name', 'Paquete de prueba')->sole();
        $this->assertNull($package->base_price);
        $this->assertSame('pending', $package->tax_display);
        $this->assertSame('Cotización personalizada', $package->priceLabel());
        $this->assertSame('Análisis bimestral', $package->included_services[1]['label']);
        $this->get(route('admin.services.show', $package))->assertOk()->assertSee('Asesoría a medida')->assertSee('Bimestral');
        $payload['labels']['fiscal_advice'] = 'Asesoría ampliada';
        $this->put(route('admin.services.update', $package), $payload)->assertRedirect();
        $this->assertSame('Asesoría ampliada', $package->fresh()->included_services[0]['label']);
    }

    public function test_duplicate_names_and_invalid_prices_are_rejected_without_writes(): void
    {
        $this->actingAs($this->admin());
        $before = Service::count();
        foreach (['-1', '1.001', '3,40', '1e3', '9999999999999.00', ''] as $bad) {
            $this->post(route('admin.services.store'), $this->payload(['base_price' => $bad]))->assertSessionHasErrors('base_price');
        }
        $this->post(route('admin.services.store'), $this->payload(['name' => '  ASESORÍA   FISCAL Y CONTABLE  ']))->assertSessionHasErrors('name');
        $this->post(route('admin.services.store'), $this->payload(['name' => 'Asesoria fiscal y contable']))->assertSessionHasErrors('name');
        $this->post(route('admin.services.store'), $this->payload(['price_type' => 'quote', 'base_price' => '0', 'price_unit' => '']))->assertSessionHasErrors('base_price');
        $this->assertSame($before, Service::count());
    }

    public function test_duration_package_references_and_automation_rules_are_enforced(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.services.store'), $this->payload(['duration_days' => '-1']))->assertSessionHasErrors('duration_days');
        $this->post(route('admin.services.store'), $this->payload(['attention_mode' => 'automated']))->assertSessionHasErrors('attention_mode');
        $this->post(route('admin.services.store'), $this->payload(['publication_type' => 'package']))->assertSessionHasErrors('included_codes');
        $this->post(route('admin.services.store'), $this->payload([
            'publication_type' => 'package', 'included_codes' => ['basic_package'], 'labels' => ['basic_package' => 'Incorrecto'],
        ]))->assertSessionHasErrors('included_codes');
        $calculator = Service::where('code', Service::TAX_CALCULATOR)->sole();
        $this->put(route('admin.services.update', $calculator), $this->payload([
            'name' => $calculator->name, 'attention_mode' => 'professional',
        ]))->assertSessionHasErrors('attention_mode');
        $this->assertSame('automated', $calculator->fresh()->attention_mode);
        $advice = Service::where('code', 'fiscal_advice')->sole();
        $this->put(route('admin.services.update', $advice), $this->payload([
            'name' => $advice->name, 'publication_type' => 'package',
            'included_codes' => ['financial_analysis'],
            'labels' => ['financial_analysis' => 'Análisis financiero'],
        ]))->assertSessionHasErrors('publication_type');
    }

    public function test_activating_and_deactivating_are_idempotent_and_do_not_delete(): void
    {
        $this->actingAs($this->admin());
        $service = Service::where('code', 'fiscal_advice')->sole();
        $this->patch(route('admin.services.state', $service), ['active' => 'invalid'])->assertSessionHasErrors('active');
        $this->assertTrue($service->fresh()->is_active);
        $this->patch(route('admin.services.state', $service), ['active' => '0'])->assertRedirect();
        $this->patch(route('admin.services.state', $service), ['active' => '0'])->assertRedirect();
        $this->assertFalse($service->fresh()->is_active);
        $this->get('/administrador/servicios?status=inactive')->assertOk()->assertSee($service->name);
        $this->patch(route('admin.services.state', $service), ['active' => '1'])->assertRedirect();
        $this->assertTrue($service->fresh()->is_active);
        $this->assertDatabaseCount('services', 11);
        $this->delete(route('admin.services.show', $service))->assertStatus(405);
    }

    public function test_fixed_seeded_packages_keep_their_agreed_pricing_modes(): void
    {
        $this->actingAs($this->admin());
        $basic = Service::where('code', 'basic_package')->sole();
        $intermediate = Service::where('code', 'intermediate_package')->sole();
        $this->put(route('admin.services.update', $basic), $this->payload(['name' => $basic->name, 'publication_type' => 'package', 'price_type' => 'quote']))->assertSessionHasErrors('price_type');
        $this->put(route('admin.services.update', $basic), $this->payload(['name' => $basic->name, 'publication_type' => 'package', 'price_unit' => 'month', 'duration_days' => '']))->assertSessionHasErrors('duration_days');
        $this->put(route('admin.services.update', $intermediate), $this->payload(['name' => $intermediate->name, 'publication_type' => 'package']))->assertSessionHasErrors('price_type');
        $this->assertSame('fixed', $basic->fresh()->price_type);
        $this->assertSame('quote', $intermediate->fresh()->price_type);
    }

    public function test_all_catalog_operations_require_verified_admin_role(): void
    {
        $service = Service::where('code', 'fiscal_advice')->sole();
        $requests = [
            ['get', route('admin.services')], ['get', route('admin.services.create')],
            ['post', route('admin.services.store')], ['get', route('admin.services.show', $service)],
            ['get', route('admin.services.edit', $service)], ['put', route('admin.services.update', $service)],
            ['patch', route('admin.services.state', $service)],
        ];
        foreach ($requests as [$method, $url]) {
            $this->{$method}($url)->assertRedirect('/login');
        }
        foreach ([[$this->admin(role: Role::CLIENTE), 403], [$this->admin(verified: false), 302]] as [$user, $status]) {
            $this->actingAs($user);
            foreach ($requests as [$method, $url]) {
                $this->{$method}($url, $this->payload())->assertStatus($status);
            }
            $this->post('/logout');
        }
        $this->assertDatabaseCount('services', 11);
    }

    public function test_catalog_posts_require_csrf_in_local_environment(): void
    {
        $this->actingAs($this->admin());
        $this->app->instance('env', 'local');
        $this->post(route('admin.services.store'), $this->payload())->assertStatus(419);
        $this->assertDatabaseCount('services', 11);
    }

    public function test_catalog_code_is_immutable_at_model_level(): void
    {
        $service = Service::where('code', Service::TAX_CALCULATOR)->sole();
        $this->expectException(LogicException::class);
        $service->code = 'changed';
        $service->save();
    }
}
