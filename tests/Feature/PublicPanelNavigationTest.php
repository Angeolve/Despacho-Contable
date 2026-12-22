<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class PublicPanelNavigationTest extends TestCase
{
    use UsesIsolatedDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateIsolatedDatabase();
        (require base_path('database/migrations/2026_12_21_000001_create_services_table.php'))->up();
        $this->seed(RoleSeeder::class);
        Notification::fake();
    }

    private function user(string $role = Role::CLIENTE, bool $verified = true): User
    {
        return User::factory()->create([
            'role_id' => Role::where('name', $role)->sole()->id,
            'email_verified_at' => $verified ? now() : null,
            'password' => 'Abcdef1!',
        ]);
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($document);
    }

    private function assertPublicAccountLinks(string $html, string $destination, string $label): void
    {
        $xpath = $this->xpath($html);
        foreach (['landing-login', 'landing-mobile-login', 'landing-footer-login'] as $class) {
            $links = $xpath->query('//a[@class="'.$class.'"]');
            $this->assertSame(1, $links->length);
            $this->assertSame(url($destination), $links->item(0)->getAttribute('href'));
            $this->assertSame($label, trim($links->item(0)->textContent));
        }
    }

    public function test_guests_keep_public_login_links_and_cannot_enter_the_client_panel(): void
    {
        $response = $this->get('/')->assertOk()->assertSee('id="servicios"', false);
        $this->assertPublicAccountLinks($response->getContent(), '/login', 'Iniciar sesión');
        $response->assertDontSee('Mi panel');
        $this->get('/cliente')->assertRedirect('/login');
        $this->assertGuest();
    }

    public static function destinations(): array
    {
        return [
            'client' => [Role::CLIENTE, true, '/cliente', 'Mi panel'],
            'administrator' => [Role::ADMINISTRADOR, true, '/administrador', 'Mi panel'],
            'unverified client' => [Role::CLIENTE, false, '/email/verify', 'Verificar correo'],
            'unverified administrator' => [Role::ADMINISTRADOR, false, '/email/verify', 'Verificar correo'],
        ];
    }

    #[DataProvider('destinations')]
    public function test_landing_account_links_respect_the_stored_role_and_verification(string $role, bool $verified, string $destination, string $label): void
    {
        $user = $this->user($role, $verified);
        $response = $this->actingAs($user)->get('/?role=cliente&redirect=/cliente')->assertOk();
        $this->assertPublicAccountLinks($response->getContent(), $destination, $label);
        $response->assertDontSee('href="'.route('login').'"', false);
        $this->assertAuthenticatedAs($user);
        if (! $verified) {
            $this->get('/cliente')->assertRedirect('/email/verify');
            $this->get('/administrador')->assertRedirect('/email/verify');
        }
    }

    #[DataProviderExternal(ClientDashboardTest::class, 'clientPaths')]
    public function test_panel_has_one_public_catalog_link_per_navigation_and_no_redundant_public_page_link(string $path): void
    {
        $response = $this->actingAs($this->user())->get($path)->assertOk()
            ->assertDontSee('Ver página pública')->assertDontSee('Ver página publica')
            ->assertDontSee('Visitar sitio público')->assertDontSee('client-public-link', false);
        $xpath = $this->xpath($response->getContent());
        $navigations = $xpath->query('//nav[@class="client-nav"]');
        $this->assertSame(2, $navigations->length);
        foreach ($navigations as $navigation) {
            $this->assertSame(6, $xpath->query('./a', $navigation)->length);
            $catalog = $xpath->query('./a[@href="'.url('/').'#servicios"]', $navigation);
            $this->assertSame(1, $catalog->length);
            $this->assertStringContainsString('Catálogo de servicios', $catalog->item(0)->textContent);
        }
        $this->assertSame(0, $xpath->query('//a[@href="'.url('/').'"]')->length);
    }

    public function test_client_can_visit_the_public_catalog_and_return_with_the_same_authenticated_session(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => 'Abcdef1!'])->assertRedirect('/cliente');
        $sessionId = session()->getId();
        $token = session()->token();
        $this->withCookie(session()->getName(), $sessionId);
        foreach (['/cliente', '/', '/cliente'] as $path) {
            // Reload authentication from the existing session rather than an actingAs override.
            $this->app['auth']->forgetGuards();
            $response = $this->get($path)->assertOk();
            $this->assertAuthenticatedAs($user);
            $this->assertSame($sessionId, session()->getId());
            $this->assertSame($token, session()->token());
            if ($path === '/') {
                $this->assertPublicAccountLinks($response->getContent(), '/cliente', 'Mi panel');
            } else {
                $response->assertSee($user->name)->assertSee('href="'.url('/').'#servicios"', false);
            }
        }
        Notification::assertNothingSent();
    }

    public function test_administrator_returns_to_the_admin_panel_without_gaining_client_access(): void
    {
        $user = $this->user(Role::ADMINISTRADOR);
        $this->post('/login', ['email' => $user->email, 'password' => 'Abcdef1!'])->assertRedirect('/administrador');
        $sessionId = session()->getId();
        $this->withCookie(session()->getName(), $sessionId);
        $this->app['auth']->forgetGuards();
        $response = $this->get('/')->assertOk();
        $this->assertPublicAccountLinks($response->getContent(), '/administrador', 'Mi panel');
        $response->assertDontSee('href="'.route('client.home').'"', false);
        $this->app['auth']->forgetGuards();
        $this->get('/administrador')->assertOk()->assertSee('Panel administrativo');
        $this->get('/cliente')->assertForbidden();
        $this->assertAuthenticatedAs($user);
        $this->assertSame($sessionId, session()->getId());
    }
}
