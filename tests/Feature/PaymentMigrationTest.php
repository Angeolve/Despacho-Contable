<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Service;
use App\Models\ServiceContract;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class PaymentMigrationTest extends TestCase
{
    use UsesIsolatedDatabase;

    public function test_existing_contract_and_receipt_are_preserved_in_history(): void
    {
        $this->migrateIsolatedDatabase();
        (require base_path('database/migrations/2026_12_21_000001_create_services_table.php'))->up();
        (require base_path('database/migrations/2026_12_21_000002_create_service_contracts_table.php'))->up();
        $this->seed(RoleSeeder::class);
        $this->seed(CatalogSeeder::class);
        Storage::fake('payment_receipts');
        $user = User::factory()->create([
            'name' => 'María', 'last_name' => 'López',
            'role_id' => Role::where('name', Role::CLIENTE)->sole()->id,
        ]);
        $service = Service::where('code', Service::TAX_CALCULATOR)->sole();
        $path = '1/comprobante-anterior.png';
        Storage::disk('payment_receipts')->put($path, 'archivo ficticio previo');
        $contract = ServiceContract::create([
            'user_id' => $user->id,
            'service_id' => $service->id,
            'internal_reference' => 'WB-HISTORICO-1',
            'confirmation_key' => str_repeat('a', 64),
            'service_snapshot' => ['code' => Service::TAX_CALCULATOR, 'name' => $service->name],
            'bank_snapshot' => ['name' => 'Banco ficticio'],
            'base_price' => '500.00', 'vat_rate' => '0.1600', 'vat_amount' => '80.00', 'total_amount' => '580.00',
            'status' => ServiceContract::PENDING_REVIEW,
            'receipt_path' => $path, 'receipt_original_name' => 'comprobante-anterior.png',
            'receipt_mime' => 'image/png', 'receipt_size' => 23, 'receipt_uploaded_at' => now(),
        ]);

        (require base_path('database/migrations/2026_12_22_000001_add_payment_reviews_to_service_contracts.php'))->up();

        $this->assertSame('Maria Lopez - Calculadora', $contract->fresh()->payment_concept);
        $this->assertSame($path, $contract->fresh()->receipt_path);
        $this->assertDatabaseCount('payment_receipts', 1);
        $receipt = $contract->receipts()->sole();
        $this->assertSame(1, $receipt->attempt_number);
        $this->assertSame($path, $receipt->receipt_path);
        $this->assertSame('pending', $receipt->review_status);
        Storage::disk('payment_receipts')->assertExists($path);
        $this->assertSame('sqlite', DB::connection()->getDriverName());
    }
}
