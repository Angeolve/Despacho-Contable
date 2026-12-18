<?php

use App\Models\User;
use App\Services\FiscalCaptureAccess;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Read-only inventory for the authorized Stage 3D local MySQL migration.
require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'wbalance_db') {
    throw new RuntimeException('Expected local MySQL database wbalance_db.');
}

$connection = DB::connection('mysql');
$tables = array_map(fn ($row) => array_values((array) $row)[0], $connection->select('SHOW TABLES'));
sort($tables);

$inventory = [];
foreach ($tables as $table) {
    $schema = $connection->select("SHOW CREATE TABLE `{$table}`")[0];
    $columns = Schema::connection('mysql')->getColumnListing($table);
    $key = in_array('id', $columns, true) ? 'id' : $columns[0];
    $hash = hash_init('sha256');
    $count = 0;
    foreach ($connection->table($table)->orderBy($key)->cursor() as $row) {
        hash_update($hash, json_encode((array) $row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $count++;
    }
    $inventory[$table] = [
        'count' => $count,
        'data_sha256' => hash_final($hash),
        'schema_sha256' => hash('sha256', array_values((array) $schema)[1]),
    ];
}

$clients = $connection->table('users')
    ->join('roles', 'roles.id', '=', 'users.role_id')
    ->select('users.id', 'users.email_verified_at', 'roles.name as role')
    ->orderBy('users.id')
    ->get()
    ->map(fn ($row) => [
        'id' => $row->id,
        'role' => $row->role,
        'verified' => $row->email_verified_at !== null,
        'local_fiscal_access' => app(FiscalCaptureAccess::class)
            ->allows(User::findOrFail($row->id)),
    ])
    ->all();

echo json_encode(['tables' => $inventory, 'accounts' => $clients], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
