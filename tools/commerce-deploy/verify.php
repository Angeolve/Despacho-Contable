<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

const TARGET_MIGRATION = '2026_12_21_000002_create_service_contracts_table';
$mode = $argv[1] ?? 'preflight';
if (! in_array($mode, ['preflight', 'prepare', 'verify'], true)) {
    throw new RuntimeException('Modo desconocido.');
}

$connection = DB::connection();
$pdo = $connection->getPdo();
$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if (config('database.default') !== 'mysql' || $database !== 'wbalance_db' || $connection->getDatabaseName() !== $database) {
    throw new RuntimeException('La conexión efectiva no es mysql/wbalance_db. Procedimiento detenido.');
}

function rows(PDO $pdo, string $sql, array $parameters = []): array
{
    $query = $pdo->prepare($sql);
    $query->execute($parameters);

    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function fingerprint(array $items): string
{
    return hash('sha256', serialize($items));
}

function inventory(PDO $pdo, string $schema): array
{
    $names = array_column(rows($pdo, 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ? ORDER BY TABLE_NAME', [$schema, 'BASE TABLE']), 'TABLE_NAME');
    $tables = [];
    foreach ($names as $name) {
        $recordHashes = [];
        $query = $pdo->query('SELECT * FROM `'.str_replace('`', '``', $name).'`');
        while ($record = $query->fetch(PDO::FETCH_ASSOC)) {
            $recordHashes[] = hash('sha256', serialize($record));
        }
        sort($recordHashes, SORT_STRING);
        $tables[$name] = ['count' => count($recordHashes), 'sha256' => hash('sha256', implode("\n", $recordHashes))];
    }

    $columns = rows($pdo, 'SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION', [$schema]);
    $indexes = rows($pdo, 'SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART, INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX', [$schema]);
    $foreignKeys = rows($pdo, 'SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION', [$schema]);
    $views = rows($pdo, 'SELECT TABLE_NAME, VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME', [$schema]);
    $triggers = rows($pdo, 'SELECT TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? ORDER BY TRIGGER_NAME', [$schema]);
    $routines = rows($pdo, 'SELECT ROUTINE_NAME, ROUTINE_TYPE, ROUTINE_DEFINITION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? ORDER BY ROUTINE_NAME', [$schema]);
    $events = rows($pdo, 'SELECT EVENT_NAME, EVENT_DEFINITION FROM information_schema.EVENTS WHERE EVENT_SCHEMA = ? ORDER BY EVENT_NAME', [$schema]);

    return [
        'tables' => $tables,
        'columns' => $columns,
        'indexes' => $indexes,
        'foreign_keys' => $foreignKeys,
        'views_sha256' => fingerprint($views),
        'triggers_sha256' => fingerprint($triggers),
        'routines_sha256' => fingerprint($routines),
        'events_sha256' => fingerprint($events),
    ];
}

function runProgram(array $command, array $environment, ?string $stdin = null): void
{
    $descriptors = [0 => ['file', $stdin ?? 'NUL', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($command, $descriptors, $pipes, null, $environment);
    if (! is_resource($process)) {
        throw new RuntimeException('No se pudo iniciar el cliente de MySQL.');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('Falló el cliente de MySQL: '.trim($stderr ?: $stdout));
    }
}

$target = rows($pdo, 'SELECT migration, batch FROM migrations WHERE migration = ?', [TARGET_MIGRATION]);
$table = rows($pdo, 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$database, 'service_contracts']);
$applied = array_column(rows($pdo, 'SELECT migration FROM migrations'), 'migration');
$files = glob(database_path('migrations/*.php')) ?: [];
$pending = array_values(array_diff(array_map(fn ($file) => basename($file, '.php'), $files), $applied));
sort($pending, SORT_STRING);

if ($mode === 'preflight') {
    if ($target !== [] || $table !== []) {
        throw new RuntimeException('La migración objetivo o la tabla ya existen; no se aplicará de nuevo.');
    }
    echo json_encode(['driver' => config('database.default'), 'effective_database' => $database, 'applied_migrations' => count($applied), 'pending_migrations' => $pending, 'target_table' => 'absent'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

$directory = storage_path('app/private/backups/commerce-4d');
$pointer = $directory.'/latest-manifest-path.txt';

if ($mode === 'prepare') {
    if ($target !== [] || $table !== []) {
        throw new RuntimeException('Estado de migración inesperado. No se modificó MySQL.');
    }
    $before = inventory($pdo, $database);
    $stamp = date('Ymd-His').'-'.bin2hex(random_bytes(3));
    $runDirectory = $directory.'/'.$stamp;
    if (! mkdir($runDirectory, 0700, true)) {
        throw new RuntimeException('No se pudo crear el respaldo privado.');
    }
    $backup = $runDirectory.'/wbalance_db.sql';
    $config = config('database.connections.mysql');
    $binary = 'D:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/';
    if (! is_file($binary.'mysqldump.exe') || ! is_file($binary.'mysql.exe')) {
        throw new RuntimeException('No se encontraron los clientes de MySQL.');
    }
    $options = ['--host='.(string) $config['host'], '--port='.(string) $config['port'], '--user='.(string) $config['username'], '--default-character-set=utf8mb4'];
    $environment = getenv();
    $environment['MYSQL_PWD'] = (string) $config['password'];
    runProgram(array_merge([$binary.'mysqldump.exe'], $options, ['--single-transaction', '--routines', '--triggers', '--events', '--set-gtid-purged=OFF', '--no-tablespaces', '--result-file='.$backup, $database]), $environment);
    if (! is_file($backup) || filesize($backup) < 1000) {
        throw new RuntimeException('Respaldo ausente o demasiado pequeño.');
    }
    $hash = hash_file('sha256', $backup);
    $dump = file_get_contents($backup);
    if ($dump === false || ! str_contains($dump, 'CREATE TABLE `services`') || ! str_contains($dump, 'CREATE TABLE `users`') || preg_match('/^\s*(CREATE\s+DATABASE|USE\s+`?wbalance_db)/mi', $dump)) {
        throw new RuntimeException('El respaldo no contiene la estructura esperada o selecciona la base original.');
    }
    unset($dump);
    $restore = 'wbalance_contract_restore_'.date('YmdHis').'_'.bin2hex(random_bytes(3));
    $pdo->exec('CREATE DATABASE `'.$restore.'` CHARACTER SET utf8mb4');
    runProgram(array_merge([$binary.'mysql.exe'], $options, ['--database='.$restore]), $environment, $backup);
    if (hash_file('sha256', $backup) !== $hash) {
        throw new RuntimeException('Cambió la huella SHA-256 durante la restauración.');
    }
    $restoredPdo = new PDO('mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$restore.';charset=utf8mb4', (string) $config['username'], (string) $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $restored = inventory($restoredPdo, $restore);
    if ($before !== $restored) {
        throw new RuntimeException('El inventario restaurado no coincide con el origen; procedimiento detenido.');
    }
    $manifest = ['source' => $database, 'created_at' => date(DATE_ATOM), 'backup' => $backup, 'backup_bytes' => filesize($backup), 'backup_sha256' => $hash, 'restore_database' => $restore, 'restore_verified' => true, 'before' => $before];
    $manifestPath = $runDirectory.'/manifest.json';
    file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    file_put_contents($pointer, $manifestPath);
    echo json_encode(['backup' => $backup, 'bytes' => filesize($backup), 'sha256' => $hash, 'restore_database' => $restore, 'restoration' => 'verified', 'table_counts' => array_map(fn ($item) => $item['count'], $before['tables']), 'existing_foreign_keys' => count($before['foreign_keys'])], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

$manifestPath = trim((string) file_get_contents($pointer));
$manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
if ($manifest['source'] !== $database || ! $manifest['restore_verified'] || hash_file('sha256', $manifest['backup']) !== $manifest['backup_sha256']) {
    throw new RuntimeException('El respaldo verificado no está disponible o cambió.');
}
if (count($target) !== 1 || $table === []) {
    throw new RuntimeException('La migración objetivo o su tabla no existen tras la ejecución.');
}
$after = inventory($pdo, $database);
$before = $manifest['before'];
foreach ($before['tables'] as $name => $expected) {
    if ($name === 'migrations') {
        if ($after['tables'][$name]['count'] !== $expected['count'] + 1) {
            throw new RuntimeException('Conteo inesperado de migraciones.');
        }
        $previous = rows($pdo, 'SELECT * FROM migrations WHERE migration <> ?', [TARGET_MIGRATION]);
        $hashes = array_map(fn ($row) => hash('sha256', serialize($row)), $previous);
        sort($hashes, SORT_STRING);
        if (hash('sha256', implode("\n", $hashes)) !== $expected['sha256']) {
            throw new RuntimeException('Cambió una migración previa.');
        }
        continue;
    }
    if (($after['tables'][$name] ?? null) !== $expected) {
        throw new RuntimeException('Cambió el contenido de la tabla previa '.$name.'.');
    }
}
foreach (['columns', 'indexes', 'foreign_keys'] as $key) {
    $old = array_values(array_filter($after[$key], fn ($row) => $row['TABLE_NAME'] !== 'service_contracts'));
    if ($old !== $before[$key]) {
        throw new RuntimeException('Cambió la estructura previa: '.$key.'.');
    }
}
foreach (['views_sha256', 'triggers_sha256', 'routines_sha256', 'events_sha256'] as $key) {
    if ($after[$key] !== $before[$key]) {
        throw new RuntimeException('Cambió un objeto previo: '.$key.'.');
    }
}
if (count($after['tables']) !== count($before['tables']) + 1 || ($after['tables']['service_contracts']['count'] ?? -1) !== 0) {
    throw new RuntimeException('La nueva tabla no está vacía o hay tablas adicionales.');
}
$newColumns = array_column(array_filter($after['columns'], fn ($row) => $row['TABLE_NAME'] === 'service_contracts'), null, 'COLUMN_NAME');
$expectedColumns = ['id', 'user_id', 'service_id', 'internal_reference', 'confirmation_key', 'service_snapshot', 'bank_snapshot', 'base_price', 'vat_rate', 'vat_amount', 'total_amount', 'status', 'receipt_path', 'receipt_original_name', 'receipt_mime', 'receipt_size', 'receipt_uploaded_at', 'cancelled_at', 'created_at', 'updated_at'];
$expectedTypes = ['id' => 'bigint unsigned', 'user_id' => 'bigint unsigned', 'service_id' => 'bigint unsigned', 'internal_reference' => 'varchar(32)', 'confirmation_key' => 'varchar(64)', 'service_snapshot' => 'json', 'bank_snapshot' => 'text', 'base_price' => 'decimal(14,2)', 'vat_rate' => 'decimal(5,4)', 'vat_amount' => 'decimal(14,2)', 'total_amount' => 'decimal(14,2)', 'status' => 'varchar(32)', 'receipt_path' => 'varchar(255)', 'receipt_original_name' => 'varchar(255)', 'receipt_mime' => 'varchar(80)', 'receipt_size' => 'int unsigned', 'receipt_uploaded_at' => 'timestamp', 'cancelled_at' => 'timestamp', 'created_at' => 'timestamp', 'updated_at' => 'timestamp'];
if (array_keys($newColumns) !== $expectedColumns || array_map(fn ($row) => $row['COLUMN_TYPE'], $newColumns) !== $expectedTypes || $newColumns['status']['COLUMN_DEFAULT'] !== 'pending_payment') {
    throw new RuntimeException('Los campos o tipos de service_contracts no coinciden con el diseño.');
}
$newKeys = array_values(array_filter($after['foreign_keys'], fn ($row) => $row['TABLE_NAME'] === 'service_contracts'));
if (count($newKeys) !== 2 || array_column($newKeys, 'REFERENCED_TABLE_NAME', 'COLUMN_NAME') !== ['service_id' => 'services', 'user_id' => 'users']) {
    throw new RuntimeException('Relaciones de service_contracts inesperadas.');
}
$rules = rows($pdo, 'SELECT k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, rc.DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS rc JOIN information_schema.KEY_COLUMN_USAGE k USING (CONSTRAINT_SCHEMA, CONSTRAINT_NAME) WHERE rc.CONSTRAINT_SCHEMA = ? AND rc.TABLE_NAME = ?', [$database, 'service_contracts']);
if (count($rules) !== 2 || array_unique(array_column($rules, 'DELETE_RULE')) !== ['RESTRICT']) {
    throw new RuntimeException('Reglas de borrado inesperadas.');
}
$newIndexes = array_values(array_filter($after['indexes'], fn ($row) => $row['TABLE_NAME'] === 'service_contracts'));
$indexMap = [];
foreach ($newIndexes as $index) {
    $indexMap[$index['INDEX_NAME']][] = $index['COLUMN_NAME'];
}
$requiredIndexes = [
    'PRIMARY' => ['id'],
    'service_contracts_internal_reference_unique' => ['internal_reference'],
    'service_contracts_user_id_confirmation_key_unique' => ['user_id', 'confirmation_key'],
    'service_contracts_user_id_status_created_at_index' => ['user_id', 'status', 'created_at'],
    'service_contracts_status_created_at_index' => ['status', 'created_at'],
];
foreach ($requiredIndexes as $name => $columns) {
    if (($indexMap[$name] ?? null) !== $columns) {
        throw new RuntimeException('Índice faltante o diferente: '.$name.'.');
    }
}
$uniqueIndexes = ['PRIMARY', 'service_contracts_internal_reference_unique', 'service_contracts_user_id_confirmation_key_unique'];
foreach ($newIndexes as $index) {
    if (in_array($index['INDEX_NAME'], $uniqueIndexes, true) && (int) $index['NON_UNIQUE'] !== 0) {
        throw new RuntimeException('La restricción única no está activa: '.$index['INDEX_NAME'].'.');
    }
}
$result = ['connection' => 'mysql/'.$database, 'migration' => $target[0], 'tables_before' => count($before['tables']), 'tables_after' => count($after['tables']), 'previous_rows_and_structure_unchanged' => true, 'new_table_rows' => 0, 'new_columns' => count($newColumns), 'new_foreign_keys' => count($newKeys), 'new_indexes' => array_keys($indexMap), 'backup_sha256' => $manifest['backup_sha256']];
file_put_contents(dirname($manifestPath).'/verification.json', json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
