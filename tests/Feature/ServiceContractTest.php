<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\PaymentReceipt;
use App\Models\Service;
use App\Models\ServiceContract;
use App\Models\User;
use App\Services\ContractPricing;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class ServiceContractTest extends TestCase
{
    use UsesIsolatedDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateIsolatedDatabase();
        (require base_path('database/migrations/2026_12_21_000001_create_services_table.php'))->up();
        (require base_path('database/migrations/2026_12_21_000002_create_service_contracts_table.php'))->up();
        (require base_path('database/migrations/2026_12_22_000001_add_payment_reviews_to_service_contracts.php'))->up();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->seed(RoleSeeder::class);
        $this->seed(CatalogSeeder::class);
        Storage::fake('payment_receipts');
        config([
            'commerce.enabled' => false,
            'commerce.prices_approved' => false,
            'commerce.bank_verified' => false,
            'commerce.local_demo_enabled' => true,
            'commerce.bank' => ['name' => 'Banco ficticio', 'beneficiary' => 'Persona ficticia', 'account' => '00000000', 'clabe' => '000000000000000000'],
        ]);
        $this->app->instance('env', 'local');
        $this->withSession(['_token' => 'isolated-contract-test-token']);
    }

    private function user(string $role = Role::CLIENTE, bool $verified = true): User
    {
        return User::factory()->create([
            'role_id' => Role::where('name', $role)->sole()->id,
            'email_verified_at' => $verified ? now() : null,
        ]);
    }

    private function enableFor(User $user): void
    {
        config(['commerce.local_demo_client_id' => $user->id]);
        $this->actingAs($user);
    }

    private function token(Service $service): string
    {
        $response = $this->get(route('client.contracts.summary', $service->code))->assertOk();

        return $response->viewData('token');
    }

    private function createContract(Service $service): ServiceContract
    {
        $this->post(route('client.contracts.store', $service->code), [
            '_token' => 'isolated-contract-test-token',
            'confirmation_token' => $this->token($service),
        ])->assertRedirect();

        return ServiceContract::query()->sole();
    }

    private function fakePng(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('pago.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lN8AAAAASUVORK5CYII='
        ));
    }

    private function sendReceipt(ServiceContract $contract): void
    {
        $this->post(route('client.contracts.receipt.store', $contract), [
            '_token' => 'isolated-contract-test-token', 'receipt' => $this->fakePng(),
        ])->assertRedirect();
    }

    public function test_default_gate_and_roles_prevent_contracting(): void
    {
        $service = Service::where('code', 'fiscal_advice')->sole();
        $client = $this->user();
        config(['commerce.local_demo_enabled' => false, 'commerce.local_demo_client_id' => $client->id]);
        $this->actingAs($client)->get(route('client.contracts.summary', $service->code))->assertForbidden();
        config(['commerce.local_demo_enabled' => true]);
        $this->actingAs($this->user())->get(route('client.contracts.summary', $service->code))->assertForbidden();
        $this->actingAs($this->user(verified: false))->get(route('client.contracts.summary', $service->code))->assertRedirect(route('verification.notice'));
        $this->actingAs($this->user(Role::ADMINISTRADOR))->get(route('client.contracts.summary', $service->code))->assertForbidden();
        $this->assertDatabaseCount('service_contracts', 0);
    }

    public function test_server_prices_snapshot_replay_and_changed_terms(): void
    {
        $client = $this->user();
        $this->enableFor($client);
        $service = Service::where('code', 'basic_package')->sole();
        $old = $this->token($service);
        $service->update(['base_price' => '1050.00']);
        $this->post(route('client.contracts.store', $service->code), ['_token' => 'isolated-contract-test-token', 'confirmation_token' => $old])
            ->assertRedirect(route('client.contracts.summary', $service->code));
        $this->assertDatabaseCount('service_contracts', 0);
        $token = $this->token($service);
        $this->post(route('client.contracts.store', $service->code), ['_token' => 'isolated-contract-test-token', 'confirmation_token' => $token])->assertRedirect();
        $this->post(route('client.contracts.store', $service->code), ['_token' => 'isolated-contract-test-token', 'confirmation_token' => $token])->assertRedirect();
        $this->assertDatabaseCount('service_contracts', 1);
        $contract = ServiceContract::sole();
        $this->assertSame('1050.00', $contract->base_price);
        $this->assertSame('168.00', $contract->vat_amount);
        $this->assertSame('1218.00', $contract->total_amount);
        $this->assertSame(30, $contract->service_snapshot['duration_days']);
        $service->update(['base_price' => '1200.00', 'description' => 'Texto actualizado después de contratar.']);
        $this->assertSame('1050.00', $contract->fresh()->base_price);
        $this->assertNotSame($service->description, $contract->fresh()->service_snapshot['description']);
    }

    public function test_inactive_or_quoted_services_cannot_be_contracted(): void
    {
        $this->enableFor($this->user());
        $service = Service::where('code', 'fiscal_advice')->sole();
        $service->update(['is_active' => false]);
        $this->get(route('client.contracts.summary', $service->code))->assertNotFound();
        $this->get(route('client.contracts.summary', 'intermediate_package'))->assertNotFound();
    }

    public function test_tax_calculator_contract_does_not_enable_calculation(): void
    {
        $this->enableFor($this->user());
        $calculator = Service::where('code', Service::TAX_CALCULATOR)->sole();
        $this->get(route('client.contracts.summary', $calculator->code))->assertOk()
            ->assertSee('La calculadora permanece cerrada durante esta etapa.');
        $this->createContract($calculator);
        $this->get(route('client.calculator'))->assertOk()->assertSee('Todavía no está habilitada.');
    }

    public function test_receipt_is_private_and_cancel_is_only_before_upload(): void
    {
        $client = $this->user();
        $this->enableFor($client);
        $contract = $this->createContract(Service::where('code', 'fiscal_advice')->sole());
        $other = $this->user();
        $this->actingAs($other)->get(route('client.contracts.show', $contract))->assertNotFound();
        $this->get(route('client.contracts.receipt', $contract))->assertNotFound();
        $this->actingAs($client);
        $this->post(route('client.contracts.receipt.store', $contract), [
            '_token' => 'isolated-contract-test-token',
            'receipt' => $this->fakePng(),
        ])->assertRedirect();
        $contract->refresh();
        $this->assertSame(ServiceContract::PENDING_REVIEW, $contract->status);
        Storage::disk('payment_receipts')->assertExists($contract->receipt_path);
        $this->get(route('client.contracts.receipt', $contract))->assertOk();
        $this->patch(route('client.contracts.cancel', $contract), ['_token' => 'isolated-contract-test-token'])->assertStatus(409);
        $this->post(route('client.contracts.receipt.store', $contract), [
            '_token' => 'isolated-contract-test-token',
            'receipt' => $this->fakePng(),
        ])->assertStatus(409);
        $this->actingAs($other)->get(route('client.contracts.receipt', $contract))->assertNotFound();
        $this->actingAs($this->user(Role::ADMINISTRADOR))->get(route('admin.contracts.receipt', $contract))->assertOk();
    }

    public function test_invalid_receipt_and_client_admin_separation(): void
    {
        $client = $this->user();
        $this->enableFor($client);
        $contract = $this->createContract(Service::where('code', 'fiscal_advice')->sole());
        $this->post(route('client.contracts.receipt.store', $contract), [
            '_token' => 'isolated-contract-test-token',
            'receipt' => UploadedFile::fake()->createWithContent('pago.pdf', 'contenido no PDF'),
        ])->assertStatus(422);
        $this->assertNull($contract->fresh()->receipt_path);
        $this->get(route('admin.contracts'))->assertForbidden();
        $this->actingAs($this->user(Role::ADMINISTRADOR))->get(route('admin.contracts'))->assertOk()
            ->assertSee($contract->internal_reference);
        $this->get(route('admin.contracts.show', $contract))->assertOk();
        $this->get(route('client.contracts.show', $contract))->assertForbidden();
    }

    public function test_cancellation_and_money_precision(): void
    {
        $service = Service::where('code', 'fiscal_advice')->sole();
        $service->update(['base_price' => '0.03']);
        $this->assertSame(['base_price' => '0.03', 'vat_rate' => '0.1600', 'vat_amount' => '0.00', 'total_amount' => '0.03'], app(ContractPricing::class)->forService($service));
        $service->update(['base_price' => '0.04']);
        $this->assertSame('0.01', app(ContractPricing::class)->forService($service)['vat_amount']);
        $this->enableFor($this->user());
        $contract = $this->createContract($service);
        $this->patch(route('client.contracts.cancel', $contract), ['_token' => 'isolated-contract-test-token'])->assertRedirect();
        $this->assertSame(ServiceContract::CANCELLED, $contract->fresh()->status);
        $this->get(route('client.services'))->assertOk()->assertSee($contract->internal_reference);
    }

    public function test_guest_login_returns_only_to_safe_contract_summary(): void
    {
        $client = $this->user();
        config(['commerce.local_demo_client_id' => $client->id]);
        $service = Service::where('code', 'fiscal_advice')->sole();
        $url = route('client.contracts.summary', $service->code);
        $this->withSession(['url.intended' => $url]);
        $this->post('/login', [
            '_token' => 'isolated-contract-test-token',
            'email' => $client->email, 'password' => 'password',
        ])->assertRedirect($url);
        $this->withSession(['_token' => 'isolated-contract-test-token']);
        $this->post('/logout', ['_token' => 'isolated-contract-test-token'])->assertRedirect('/login');
        $this->withSession(['_token' => 'isolated-contract-test-token', 'url.intended' => 'https://malicious.invalid/contratar/fiscal_advice']);
        $this->post('/login', [
            '_token' => 'isolated-contract-test-token',
            'email' => $client->email, 'password' => 'password',
        ])->assertRedirect(route('client.home'));
    }

    public function test_contract_posts_require_csrf_in_local_environment(): void
    {
        $client = $this->user();
        $this->enableFor($client);
        $service = Service::where('code', 'fiscal_advice')->sole();
        $token = $this->token($service);
        $this->post(route('client.contracts.store', $service->code), ['confirmation_token' => $token])
            ->assertStatus(419);
        $this->assertDatabaseCount('service_contracts', 0);
    }

    public function test_admin_filters_and_pdf_receipt(): void
    {
        $client = $this->user();
        $this->enableFor($client);
        $contract = $this->createContract(Service::where('code', 'fiscal_advice')->sole());
        $this->post(route('client.contracts.receipt.store', $contract), [
            '_token' => 'isolated-contract-test-token',
            'receipt' => UploadedFile::fake()->createWithContent('transferencia.pdf', "%PDF-1.4\n1 0 obj\nendobj\n%%EOF"),
        ])->assertRedirect();
        $this->assertSame('application/pdf', $contract->fresh()->receipt_mime);
        $admin = $this->user(Role::ADMINISTRADOR);
        $this->actingAs($admin)->get(route('admin.contracts', ['q' => $contract->internal_reference, 'status' => 'pending_review']))
            ->assertOk()->assertSee($contract->internal_reference);
        $this->get(route('admin.contracts', ['status' => 'cancelled']))->assertOk()->assertDontSee($contract->internal_reference);
        $this->get(route('admin.contracts.receipt', $contract))->assertOk();
        $receipt = $contract->receipts()->sole();
        $this->get(route('admin.payments.show', $contract))->assertOk()->assertSee('Vista previa del comprobante PDF');
        $this->get(route('admin.payments.receipt', [$contract, $receipt]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_payment_concept_is_saved_and_calculator_stays_locked(): void
    {
        $client = $this->user();
        $client->update(['name' => 'María', 'last_name' => 'López']);
        $this->enableFor($client);
        $contract = $this->createContract(Service::where('code', Service::TAX_CALCULATOR)->sole());
        $this->assertSame('Maria Lopez - Calculadora', $contract->payment_concept);
        $this->get(route('client.contracts.show', $contract))->assertOk()->assertSee('Copiar concepto de pago');
        $this->sendReceipt($contract);
        $admin = $this->user(Role::ADMINISTRADOR);
        $receipt = $contract->receipts()->sole();
        $this->actingAs($admin)->patch(route('admin.payments.confirm', $contract), [
            '_token' => 'isolated-contract-test-token', 'receipt_id' => $receipt->id, 'bank_credit_verified' => '1',
        ])->assertRedirect();
        $this->actingAs($client)->get(route('client.calculator'))->assertOk()->assertSee('Todavía no está habilitada.');
        $this->assertSame(ServiceContract::PAYMENT_CONFIRMED, $contract->fresh()->status);
    }

    public function test_rejection_resubmission_and_confirmation_keep_all_receipts(): void
    {
        $client = $this->user();
        $this->enableFor($client);
        $contract = $this->createContract(Service::where('code', 'basic_package')->sole());
        $originalTotal = $contract->total_amount;
        $this->sendReceipt($contract);
        $first = $contract->receipts()->sole();
        $oldPath = $first->receipt_path;
        $admin = $this->user(Role::ADMINISTRADOR);
        $this->actingAs($admin)->patch(route('admin.payments.reject', $contract), [
            '_token' => 'isolated-contract-test-token', 'receipt_id' => $first->id,
            'rejection_reason' => 'El comprobante no muestra el abono completo.',
        ])->assertRedirect();
        $this->assertSame(ServiceContract::PAYMENT_REJECTED, $contract->fresh()->status);
        $this->assertSame($admin->id, $first->fresh()->reviewed_by);
        $this->assertNotNull($first->fresh()->reviewed_at);
        $this->actingAs($client)->get(route('client.contracts.show', $contract))->assertOk()
            ->assertSee('El comprobante no muestra el abono completo.')->assertSee('Adjuntar archivo');
        $this->sendReceipt($contract);
        $contract->refresh();
        $second = $contract->receipts()->orderByDesc('attempt_number')->firstOrFail();
        $this->assertSame(2, $second->attempt_number);
        $this->assertSame(ServiceContract::PENDING_REVIEW, $contract->status);
        $this->assertDatabaseCount('payment_receipts', 2);
        Storage::disk('payment_receipts')->assertExists($oldPath);
        $this->get(route('client.contracts.receipts.history', [$contract, $first]))->assertOk();
        $this->actingAs($admin)->patch(route('admin.payments.confirm', $contract), [
            '_token' => 'isolated-contract-test-token', 'receipt_id' => $first->id, 'bank_credit_verified' => '1',
        ])->assertStatus(409);
        $this->patch(route('admin.payments.confirm', $contract), [
            '_token' => 'isolated-contract-test-token', 'receipt_id' => $second->id, 'bank_credit_verified' => '1',
        ])->assertRedirect();
        $contract->refresh();
        $this->assertSame(ServiceContract::PAYMENT_CONFIRMED, $contract->status);
        $this->assertMatchesRegularExpression('/^WB-P-\d{4}-[0-9A-HJKMNP-TV-Z]{26}$/', $contract->payment_folio);
        $this->assertSame($admin->id, $contract->payment_confirmed_by);
        $this->assertNotNull($contract->payment_confirmed_at);
        $this->assertSame(30, (int) $contract->service_started_at->diffInDays($contract->service_ends_at));
        $this->assertSame($originalTotal, $contract->total_amount);
        $this->assertSame(PaymentReceipt::REJECTED, $first->fresh()->review_status);
        $this->assertSame(PaymentReceipt::CONFIRMED, $second->fresh()->review_status);
        Storage::disk('payment_receipts')->assertExists($oldPath);
        Storage::disk('payment_receipts')->assertExists($second->receipt_path);
        $this->actingAs($client)->get(route('client.contracts.show', $contract))->assertOk()
            ->assertSee($contract->payment_folio)->assertSee('Vencimiento');
    }

    public function test_payment_decisions_require_admin_verification_and_valid_reason(): void
    {
        $client = $this->user();
        $this->enableFor($client);
        $contract = $this->createContract(Service::where('code', 'fiscal_advice')->sole());
        $this->sendReceipt($contract);
        $receipt = $contract->receipts()->sole();
        $this->patch(route('admin.payments.confirm', $contract), ['_token' => 'isolated-contract-test-token', 'receipt_id' => $receipt->id, 'bank_credit_verified' => '1'])->assertForbidden();
        $this->get(route('admin.payments.receipt', [$contract, $receipt]))->assertForbidden();
        $other = $this->user();
        $this->actingAs($other)->get(route('client.contracts.receipts.history', [$contract, $receipt]))->assertNotFound();
        $admin = $this->user(Role::ADMINISTRADOR);
        $this->actingAs($admin)->get(route('admin.payments'))->assertOk()->assertSee($contract->internal_reference);
        $this->get(route('admin.payments', ['q' => $contract->internal_reference, 'status' => 'pending_review']))->assertOk()->assertSee($contract->internal_reference);
        $this->get(route('admin.payments', ['status' => 'payment_rejected']))->assertOk()->assertDontSee($contract->internal_reference);
        $this->get(route('admin.payments.show', $contract))->assertOk()->assertSee($contract->payment_concept);
        $this->get(route('admin.payments.receipt', [$contract, $receipt]))->assertOk();
        $this->patch(route('admin.payments.confirm', $contract), ['receipt_id' => $receipt->id, 'bank_credit_verified' => '1'])->assertStatus(419);
        $this->patch(route('admin.payments.confirm', $contract), ['_token' => 'isolated-contract-test-token', 'receipt_id' => $receipt->id])->assertSessionHasErrors('bank_credit_verified');
        $this->patch(route('admin.payments.reject', $contract), ['_token' => 'isolated-contract-test-token', 'receipt_id' => $receipt->id, 'rejection_reason' => '  '])->assertSessionHasErrors('rejection_reason');
        $this->assertSame(ServiceContract::PENDING_REVIEW, $contract->fresh()->status);
        $this->actingAs($this->user(Role::ADMINISTRADOR, verified: false))->get(route('admin.payments.show', $contract))->assertRedirect(route('verification.notice'));
    }

    public function test_confirmation_is_single_and_immutable_with_professional_contact(): void
    {
        $client = $this->user();
        $this->enableFor($client);
        $contract = $this->createContract(Service::where('code', 'fiscal_advice')->sole());
        $originalTotal = $contract->total_amount;
        $this->sendReceipt($contract);
        $receipt = $contract->receipts()->sole();
        $admin = $this->user(Role::ADMINISTRADOR);
        $payload = ['_token' => 'isolated-contract-test-token', 'receipt_id' => $receipt->id, 'bank_credit_verified' => '1', 'total_amount' => '0.01', 'payment_folio' => 'FORGED'];
        $this->actingAs($admin)->patch(route('admin.payments.confirm', $contract), $payload)->assertRedirect();
        $folio = $contract->fresh()->payment_folio;
        $this->assertNotSame('FORGED', $folio);
        $this->assertSame($originalTotal, $contract->fresh()->total_amount);
        $this->patch(route('admin.payments.confirm', $contract), $payload)->assertStatus(409);
        $this->patch(route('admin.payments.reject', $contract), ['_token' => 'isolated-contract-test-token', 'receipt_id' => $receipt->id, 'rejection_reason' => 'No se encontró el pago.'])->assertStatus(409);
        $this->assertSame($folio, $contract->fresh()->payment_folio);
        $this->assertDatabaseCount('payment_receipts', 1);
        $this->actingAs($client)->get(route('client.contracts.show', $contract))->assertOk()
            ->assertSee('Continuar atención por WhatsApp')->assertSee('529992393507')->assertSee($folio);
        $this->expectException(\LogicException::class);
        $contract->fresh()->update(['total_amount' => '1.00']);
    }
}
