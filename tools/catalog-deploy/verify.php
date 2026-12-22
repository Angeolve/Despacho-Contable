<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$mode = $argv[1] ?? 'preflight';
$config = config('database.connections.mysql');
$connection = DB::connection();
$pdo = $connection->getPdo();
$actual = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if (config('database.default') !== 'mysql' || $actual !== 'wbalance_db' || $connection->getDatabaseName() !== 'wbalance_db') {
    throw new RuntimeException('Conexión efectiva distinta de mysql/wbalance_db; procedimiento detenido.');
}

$backupDir = storage_path('app/private/backups/catalog-4b');
$manifestPath = $backupDir.'/manifest.json';

function queryRows(PDO $pdo, string $sql, array $params = []): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function inventory(PDO $pdo, string $schema): array
{
    $tables = queryRows($pdo, 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ? ORDER BY TABLE_NAME', [$schema, 'BASE TABLE']);
    $result = [];
    foreach ($tables as $table) {
        $name = $table['TABLE_NAME'];
        $statement = $pdo->query('SELECT * FROM `'.str_replace('`', '``', $name).'`');
        $hashes = [];
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $hashes[] = hash('sha256', serialize($row));
        }
        sort($hashes, SORT_STRING);
        $result[$name] = ['count' => count($hashes), 'sha256' => hash('sha256', implode("\n", $hashes))];
    }
    $foreignKeys = queryRows($pdo, 'SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION', [$schema]);
    $objects = queryRows($pdo, 'SELECT TABLE_NAME, VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME', [$schema]);
    $triggers = queryRows($pdo, 'SELECT TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? ORDER BY TRIGGER_NAME', [$schema]);
    $routines = queryRows($pdo, 'SELECT ROUTINE_NAME, ROUTINE_TYPE, ROUTINE_DEFINITION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? ORDER BY ROUTINE_NAME', [$schema]);
    $events = queryRows($pdo, 'SELECT EVENT_NAME, EVENT_DEFINITION FROM information_schema.EVENTS WHERE EVENT_SCHEMA = ? ORDER BY EVENT_NAME', [$schema]);

    return [
        'tables' => $result,
        'foreign_keys_count' => count($foreignKeys),
        'foreign_keys_sha256' => hash('sha256', serialize($foreignKeys)),
        'views_sha256' => hash('sha256', serialize($objects)),
        'triggers_sha256' => hash('sha256', serialize($triggers)),
        'routines_sha256' => hash('sha256', serialize($routines)),
        'events_sha256' => hash('sha256', serialize($events)),
    ];
}

function runProgram(array $args, array $env, ?string $stdinFile = null): void
{
    $descriptors = [0 => $stdinFile ? ['file', $stdinFile, 'r'] : ['file', 'NUL', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($args, $descriptors, $pipes, null, $env);
    if (!is_resource($process)) {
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

if ($mode === 'preflight') {
    $status = queryRows($pdo, 'SELECT migration, batch FROM migrations ORDER BY batch, migration');
    $target = '2026_12_21_000001_create_services_table';
    if (in_array($target, array_column($status, 'migration'), true)) {
        throw new RuntimeException('La migración del catálogo ya figura aplicada.');
    }
    $exists = queryRows($pdo, 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$actual, 'services']);
    if ($exists !== []) {
        throw new RuntimeException('Ya existe la tabla services sin la migración registrada.');
    }
    echo json_encode(['connection' => $actual, 'driver' => config('database.default'), 'migration_count' => count($status), 'target_status' => 'pending', 'services_table' => 'absent'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit(0);
}

if ($mode === 'prepare') {
    if (is_file($manifestPath)) {
        throw new RuntimeException('Ya existe un manifiesto de respaldo; no se sobrescribirá.');
    }
    if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
        throw new RuntimeException('No se pudo crear el directorio privado de respaldo.');
    }
    $before = inventory($pdo, $actual);
    $stamp = date('Ymd-His');
    $backup = $backupDir.'/wbalance_db-'.$stamp.'.sql';
    $temp = 'wbalance_restore_check_'.date('YmdHis').'_'.bin2hex(random_bytes(3));
    $bin = 'D:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/';
    $common = ['--host='.(string) $config['host'], '--port='.(string) $config['port'], '--user='.(string) $config['username'], '--default-character-set=utf8mb4'];
    $env = getenv();
    $env['MYSQL_PWD'] = (string) $config['password'];
    runProgram(array_merge([$bin.'mysqldump.exe'], $common, ['--single-transaction', '--routines', '--triggers', '--events', '--set-gtid-purged=OFF', '--no-tablespaces', '--result-file='.$backup, $actual]), $env);
    if (!is_file($backup) || filesize($backup) < 100) {
        throw new RuntimeException('Respaldo vacío o ausente.');
    }
    $sha = hash_file('sha256', $backup);
    $dump = file_get_contents($backup);
    if ($dump === false || preg_match('/^\s*(CREATE\s+DATABASE|USE\s+`?wbalance_db)/mi', $dump)) {
        throw new RuntimeException('El respaldo contiene instrucciones de selección o creación de la base original.');
    }
    unset($dump);
    $pdo->exec('CREATE DATABASE `'.$temp.'` CHARACTER SET utf8mb4');
    runProgram(array_merge([$bin.'mysql.exe'], $common, ['--database='.$temp]), $env, $backup);
    if (hash_file('sha256', $backup) !== $sha) {
        throw new RuntimeException('Cambió la huella SHA-256 del respaldo durante la prueba.');
    }
    $restoredPdo = new PDO('mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$temp.';charset=utf8mb4', (string) $config['username'], (string) $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $restored = inventory($restoredPdo, $temp);
    if ($before !== $restored) {
        throw new RuntimeException('La restauración aislada no coincide con el inventario original; procedimiento detenido.');
    }
    $manifest = ['source' => $actual, 'created_at' => date(DATE_ATOM), 'backup' => $backup, 'backup_bytes' => filesize($backup), 'backup_sha256' => $sha, 'restore_database' => $temp, 'restore_verified' => true, 'before' => $before];
    file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    echo json_encode(['backup' => $backup, 'backup_bytes' => filesize($backup), 'sha256' => $sha, 'restore_database' => $temp, 'restore_verified' => true, 'table_counts' => array_map(fn ($row) => $row['count'], $before['tables']), 'foreign_keys_count' => $before['foreign_keys_count']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit(0);
}

if ($mode === 'verify') {
    $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    if (!$manifest['restore_verified'] || hash_file('sha256', $manifest['backup']) !== $manifest['backup_sha256']) {
        throw new RuntimeException('El respaldo ya no coincide con el manifiesto.');
    }
    $after = inventory($pdo, $actual);
    $before = $manifest['before'];
    foreach ($before['tables'] as $name => $row) {
        if ($name === 'migrations') {
            if ($after['tables'][$name]['count'] !== $row['count'] + 1) {
                throw new RuntimeException('Conteo inesperado en migrations.');
            }
            $migrationRows = queryRows($pdo, 'SELECT * FROM migrations WHERE migration <> ?', ['2026_12_21_000001_create_services_table']);
            $migrationHashes = array_map(fn ($item) => hash('sha256', serialize($item)), $migrationRows);
            sort($migrationHashes, SORT_STRING);
            if (hash('sha256', implode("\n", $migrationHashes)) !== $row['sha256']) {
                throw new RuntimeException('Cambió una migración anterior.');
            }
            continue;
        }
        if (($after['tables'][$name] ?? null) !== $row) {
            throw new RuntimeException('Se modificaron registros previos de '.$name.'.');
        }
    }
    foreach (['foreign_keys_count', 'foreign_keys_sha256', 'views_sha256', 'triggers_sha256', 'routines_sha256', 'events_sha256'] as $key) {
        if ($before[$key] !== $after[$key]) {
            throw new RuntimeException('Cambió la huella de '.$key.'.');
        }
    }
    $target = queryRows($pdo, 'SELECT migration, batch FROM migrations WHERE migration = ?', ['2026_12_21_000001_create_services_table']);
    if (count($target) !== 1 || !isset($after['tables']['services'])) {
        throw new RuntimeException('La migración o la tabla services no está en el estado esperado.');
    }
    $services = queryRows($pdo, 'SELECT code, name, publication_type, attention_mode, price_type, base_price, price_unit, tax_display, price_provisional, duration_days, is_active FROM services ORDER BY code');
    $byCode = array_column($services, null, 'code');
    $individuals = array_filter($services, fn ($s) => $s['publication_type'] === 'individual');
    $packages = array_filter($services, fn ($s) => $s['publication_type'] === 'package');
    $automated = array_values(array_column(array_filter($services, fn ($s) => $s['attention_mode'] === 'automated'), 'code'));
    $basic = $byCode['basic_package'] ?? [];
    $intermediate = $byCode['intermediate_package'] ?? [];
    $packageRows = queryRows($pdo, 'SELECT code, included_services FROM services WHERE publication_type = ? ORDER BY code', ['package']);
    $components = [];
    foreach ($packageRows as $package) {
        $items = json_decode($package['included_services'], true, 512, JSON_THROW_ON_ERROR);
        $components[$package['code']] = count($items);
    }
    if (count($services) !== 11 || count($individuals) !== 9 || count($packages) !== 2 || $automated !== ['tax_calculator']
        || !isset($byCode['annual_return']) || $byCode['annual_return']['publication_type'] !== 'individual'
        || ($basic['base_price'] ?? null) !== '1000.00' || ($basic['tax_display'] ?? null) !== 'plus_iva' || (int) ($basic['duration_days'] ?? 0) !== 30
        || ($intermediate['price_type'] ?? null) !== 'quote' || !array_key_exists('base_price', $intermediate) || $intermediate['base_price'] !== null
        || ($components['basic_package'] ?? null) !== 5 || ($components['intermediate_package'] ?? null) !== 7
        || count(array_filter($individuals, fn ($s) => (int) $s['price_provisional'] === 1)) !== 9) {
        throw new RuntimeException('El contenido del catálogo no coincide con los requisitos aprobados.');
    }
    $summary = ['migration' => $target[0], 'services' => count($services), 'individuals' => count($individuals), 'packages' => count($packages), 'package_components' => $components, 'automated' => $automated, 'existing_data_unchanged' => true, 'foreign_keys_unchanged' => true, 'backup_sha256_valid' => true, 'services_sha256' => $after['tables']['services']['sha256']];
    file_put_contents($backupDir.'/verification.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit(0);
}

throw new RuntimeException('Modo desconocido.');
