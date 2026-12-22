<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use UsesIsolatedDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateIsolatedDatabase();
        $this->seed(RoleSeeder::class);
    }

    private function account(string $role = Role::ADMINISTRADOR, bool $verified = true): User
    {
        return User::factory()->create([
            'name' => 'Elisa María', 'last_name' => 'Pérez Gómez',
            'email' => 'administrador@example.test', 'phone' => '5512345678',
            'role_id' => Role::where('name', $role)->sole()->id,
            'email_verified_at' => $verified ? now() : null,
            'password' => Hash::make('Abcdef1!'),
        ]);
    }

    public static function pages(): array
    {
        return [
            'home' => ['/administrador', 'Inicio'],
            'services' => ['/administrador/servicios', 'Servicios'],
            'contracts' => ['/administrador/contrataciones', 'Contrataciones'],
            'payments' => ['/administrador/pagos', 'Pagos'],
            'customers' => ['/administrador/clientes', 'Clientes'],
            'requests' => ['/administrador/solicitudes-validacion', 'Solicitudes de validación'],
            'profile' => ['/administrador/perfil', 'Mi perfil'],
        ];
    }

    public static function paths(): array
    {
        return array_map(fn (array $page) => [$page[0]], self::pages());
    }

    #[DataProvider('pages')]
    public function test_verified_admin_can_open_each_page_with_active_navigation(string $path, string $title): void
    {
        $user = $this->account();
        $response = $this->actingAs($user)->get($path)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee($title)->assertSee($user->name)->assertSee($user->last_name)
            ->assertSee('images/wa-balance-logo.svg', false)
            ->assertSee('data-menu-label="administrador"', false)
            ->assertSee('href="'.route('admin.profile').'"', false)
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('name="_token"', false);

        $document = new \DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//h1')->length);
        $this->assertSame(2, $xpath->query('//nav//a[@aria-current="page"]')->length);
        foreach ($xpath->query('//nav//a[@aria-current="page"]') as $link) {
            $this->assertSame(url($path), $link->getAttribute('href'));
            $this->assertSame(1, $xpath->query('.//*[local-name()="svg"]', $link)->length);
        }
        foreach (self::pages() as [$destination]) {
            $response->assertSee('href="'.url($destination).'"', false);
        }
    }

    #[DataProvider('paths')]
    public function test_guests_are_redirected_to_login(string $path): void
    {
        $this->get($path)->assertRedirect('/login');
    }

    #[DataProvider('paths')]
    public function test_clients_are_forbidden(string $path): void
    {
        $this->actingAs($this->account(Role::CLIENTE))->get($path)->assertForbidden();
    }

    #[DataProvider('paths')]
    public function test_unverified_admins_are_redirected_to_verification(string $path): void
    {
        $this->actingAs($this->account(verified: false))->get($path)->assertRedirect('/email/verify');
    }

    public function test_header_shows_full_name_initial_and_account_actions(): void
    {
        $user = $this->account();
        $response = $this->actingAs($user)->get('/administrador')->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $summary = '//details[@data-client-account]/summary';
        $this->assertSame('Elisa María Pérez Gómez', $xpath->evaluate('normalize-space('.$summary.'//strong)'));
        $this->assertSame('E', $xpath->evaluate('normalize-space('.$summary.'/span[@class="client-avatar"])'));
        $this->assertSame('Administrador', $xpath->evaluate('normalize-space('.$summary.'/span[@class="client-account-copy"]/span)'));
        $this->assertSame(1, $xpath->query('//div[@id="admin-account-options"]/a[@href="'.route('admin.profile').'"]')->length);
        $this->assertSame(1, $xpath->query('//div[@id="admin-account-options"]//form[@method="post"][@action="'.route('logout').'"]//input[@name="_token"]')->length);
    }

    public function test_home_shows_future_areas_without_fictitious_metrics(): void
    {
        $this->actingAs($this->account())->get('/administrador')->assertOk()
            ->assertSee('Los indicadores y las actividades pendientes aparecerán aquí')
            ->assertSee('Próximamente')->assertDontSee('clientes activos')
            ->assertDontSee('ventas totales')->assertDontSee('name="income"', false);
    }

    public function test_future_sections_do_not_expose_write_actions(): void
    {
        $this->actingAs($this->account());
        foreach (array_slice(self::pages(), 2, 4) as [$path]) {
            $response = $this->get($path)->assertOk()->assertSee('Próximamente');
            $document = new \DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $this->assertSame(0, (new \DOMXPath($document))->query('//main//form | //main//input | //main//button')->length);
            $this->post($path, ['name' => 'Cambio'])->assertStatus(405);
        }
    }

    public function test_catalog_explains_why_it_is_unavailable_before_the_authorized_migration(): void
    {
        $this->actingAs($this->account())->get('/administrador/servicios')->assertOk()
            ->assertSee('Instalación pendiente')->assertDontSee('Crear publicación');
    }

    public function test_profile_is_read_only_and_scoped_to_authenticated_admin(): void
    {
        $user = $this->account();
        $other = User::factory()->create(['name' => 'Otro', 'last_name' => 'Usuario', 'email' => 'otro@example.test']);
        $before = $user->fresh()->getAttributes();
        $response = $this->actingAs($user)->get('/administrador/perfil?user_id='.$other->id)
            ->assertOk()->assertSee('Solo lectura')->assertSee($user->email)
            ->assertDontSee($other->email)->assertDontSee($other->name);
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $this->assertSame(0, (new \DOMXPath($document))->query('//main//form | //main//input')->length);
        foreach (['post', 'put', 'patch', 'delete'] as $method) {
            $this->{$method}('/administrador/perfil', ['name' => 'Cambio'])->assertStatus(405);
        }
        $this->get('/administrador/perfil/'.$other->id)->assertNotFound();
        $this->assertSame($before, $user->fresh()->getAttributes());
    }

    public function test_admin_login_and_logout_close_the_session(): void
    {
        $this->account();
        $this->post('/login', ['email' => 'administrador@example.test', 'password' => 'Abcdef1!'])
            ->assertRedirect('/administrador');
        $this->get('/administrador')->assertOk();
        $sessionId = session()->getId();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNotSame($sessionId, session()->getId());
        $this->get('/administrador')->assertRedirect('/login');
    }
}
