<?php

// Verify the demo's real upgrade path on its own disposable SQLite, never on the user's demo.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__.'/Runtime.php';
require __DIR__.'/Notice.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use WBalance\FiscalDemo\Runtime;

putenv('WBALANCE_FISCAL_DEMO_INSTANCE=qa-'.bin2hex(random_bytes(6)));
$isolatedCache = Runtime::directory().'/cache';
if (! is_dir($isolatedCache) && ! mkdir($isolatedCache, 0700, true)) {
    throw new RuntimeException('No se pudo preparar el caché aislado para la prueba.');
}
foreach (['packages.php', 'services.php'] as $manifest) {
    file_put_contents($isolatedCache.'/'.$manifest, '<?php return ["stale" => true];');
}
$settings = Runtime::prepare(0);
foreach (['packages.php', 'services.php'] as $manifest) {
    if (is_file($isolatedCache.'/'.$manifest)) {
        throw new RuntimeException('Se conservó un manifiesto de proveedores obsoleto.');
    }
}
putenv('WBALANCE_FISCAL_DEMO_TOKEN='.$settings['token']);
$app = Runtime::application($settings);
$app->make(Kernel::class)->bootstrap();
Runtime::assertDatabase();
foreach ([
    '0001_01_01_000000_create_users_table.php',
    '2026_10_15_054134_create_roles_table.php',
    '2026_10_15_054215_add_role_id_to_users_table.php',
    '2026_10_15_073546_add_last_name_to_users_table.php',
    '2026_10_15_075825_add_privacy_acceptance_to_users_table.php',
    '2026_10_30_000001_create_fiscal_captures_table.php',
    '2026_10_30_000002_create_fiscal_employers_table.php',
    '2026_10_30_000003_create_fiscal_deductions_table.php',
] as $migration) {
    (require Runtime::root().'/database/migrations/'.$migration)->up();
}
$role = Role::create(['name' => Role::CLIENTE]);
$user = new User(['name' => 'Cliente', 'last_name' => 'Demostración', 'email' => 'cliente@demo.invalid', 'phone' => '0000000000', 'password' => bin2hex(random_bytes(32))]);
$user->role()->associate($role);
$user->email_verified_at = now();
$user->save();
$capture = $user->fiscalCaptures()->create(['institution_type' => 'both', 'changed_employment' => true]);
$capture->employers()->create(['position' => 1, 'taxable_income' => '98765.43', 'exempt_income' => '0', 'subsidy_state' => 'unknown']);
$capture->deductions()->create(['category' => 'tuition', 'amount' => '100', 'education_level' => 'Primaria', 'beneficiary_reference' => 'Alumno anterior']);
$tables = ['roles', 'users', 'fiscal_captures', 'fiscal_employers', 'fiscal_deductions'];
$snapshot = fn () => array_map(fn ($table) => array_map(fn ($row) => (array) $row, DB::table($table)->orderBy('id')->get()->all()), $tables);
$before = $snapshot();
Runtime::initialize($app);
$after = $snapshot();
foreach ($before as $table => $rows) {
    if (count($after[$table]) !== count($rows)) {
        throw new RuntimeException('La actualización cambió el número de registros anteriores.');
    }
    foreach ($rows as $index => $row) {
        $preserved = array_intersect_key($after[$table][$index], $row);
        ksort($row);
        ksort($preserved);
        if ($row !== $preserved) {
            throw new RuntimeException('La actualización cambió un valor histórico.');
        }
    }
}
if ($capture->fresh()->form_version !== 1 || $capture->employers()->first()->annual_gross_income !== null) {
    throw new RuntimeException('La actualización reinterpretó una captura anterior.');
}
Runtime::initialize($app);
$backups = glob(Runtime::directory().'/before-simplified-*.sqlite');
if (count($backups) !== 1 || (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys !== 1) {
    throw new RuntimeException('No se confirmó respaldo único, idempotencia e integridad referencial.');
}
DB::purge();
$process = proc_open([PHP_BINARY, __DIR__.'/console.php', 'clean'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, Runtime::root(), options: ['bypass_shell' => true]);
fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
if (proc_close($process) !== 0) {
    throw new RuntimeException('No se pudo limpiar exclusivamente el SQLite de prueba: '.$stdout.$stderr);
}
echo "OK: actualización SQLite con respaldo, conservación histórica, idempotencia y claves foráneas. MySQL no utilizado.\n";
