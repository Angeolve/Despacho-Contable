<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$mode = $argv[1] ?? 'preflight';
if (! in_array($mode, ['preflight', 'apply'], true)) {
    throw new RuntimeException('Modo desconocido.');
}

$connection = DB::connection();
$pdo = $connection->getPdo();
$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if (config('database.default') !== 'mysql' || $database !== 'wbalance_db' || $connection->getDatabaseName() !== $database) {
    throw new RuntimeException('La conexión efectiva no es mysql/wbalance_db.');
}

$targets = [
    1 => 'tax_calculator',
    2 => 'annual_return',
    3 => 'fiscal_advice',
    4 => 'periodic_taxes',
    5 => 'sat_procedures',
    6 => 'electronic_invoicing',
    7 => 'basic_payroll',
    8 => 'basic_accounting',
    9 => 'financial_analysis',
];

function rows(PDO $pdo, string $sql): array
{
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function assertCatalog(PDO $pdo, array $targets): array
{
    $services = rows($pdo, 'SELECT * FROM services ORDER BY id');
    if (count($services) !== 11) {
        throw new RuntimeException('Se esperaban exactamente 11 publicaciones.');
    }
    $byId = array_column($services, null, 'id');
    foreach ($targets as $id => $code) {
        $item = $byId[$id] ?? null;
        if ($item === null || $item['code'] !== $code || $item['publication_type'] !== 'individual'
            || $item['price_type'] !== 'fixed' || $item['tax_display'] !== 'pending' || $item['base_price'] === null) {
            throw new RuntimeException("El servicio {$id}/{$code} no coincide con el estado autorizado.");
        }
    }
    $basic = $byId[10] ?? null;
    $intermediate = $byId[11] ?? null;
    if ($basic === null || $basic['code'] !== 'basic_package' || $basic['price_type'] !== 'fixed' || $basic['tax_display'] !== 'plus_iva'
        || $intermediate === null || $intermediate['code'] !== 'intermediate_package' || $intermediate['price_type'] !== 'quote'
        || $intermediate['base_price'] !== null || $intermediate['tax_display'] !== 'pending') {
        throw new RuntimeException('Los paquetes no coinciden con el estado autorizado.');
    }

    return $services;
}

function inventory(PDO $pdo): array
{
    $tables = array_column(rows($pdo, 'SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'), 'Tables_in_wbalance_db');
    sort($tables, SORT_STRING);
    $result = [];
    foreach ($tables as $table) {
        $hashes = [];
        foreach (rows($pdo, 'SELECT * FROM `'.str_replace('`', '``', $table).'`') as $row) {
            $hashes[] = hash('sha256', serialize($row));
        }
        sort($hashes, SORT_STRING);
        $result[$table] = ['count' => count($hashes), 'sha256' => hash('sha256', implode("\n", $hashes))];
    }

    return $result;
}

$before = assertCatalog($pdo, $targets);
if ($mode === 'preflight') {
    echo json_encode([
        'database' => $database,
        'target_count' => count($targets),
        'targets' => array_map(fn ($id, $code) => ['id' => $id, 'code' => $code, 'price_type' => 'fixed', 'tax_display' => 'pending'], array_keys($targets), array_values($targets)),
        'basic_package' => ['id' => 10, 'tax_display' => 'plus_iva'],
        'intermediate_package' => ['id' => 11, 'price_type' => 'quote', 'tax_display' => 'pending'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

$stamp = (new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))->format('Ymd-His');
$directory = storage_path('app/private/backups/catalog-tax-4c/'.$stamp.'-'.bin2hex(random_bytes(3)));
if (! mkdir($directory, 0700, true)) {
    throw new RuntimeException('No se pudo crear el directorio privado del respaldo.');
}
$backup = $directory.'/wbalance_db.sql';
$config = config('database.connections.mysql');
$binary = 'D:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqldump.exe';
if (! is_file($binary)) {
    throw new RuntimeException('No se encontró mysqldump; no se modificó MySQL.');
}
$command = [
    $binary, '--host='.(string) $config['host'], '--port='.(string) $config['port'],
    '--user='.(string) $config['username'], '--default-character-set=utf8mb4',
    '--single-transaction', '--routines', '--triggers', '--events',
    '--set-gtid-purged=OFF', '--no-tablespaces', '--result-file='.$backup, $database,
];
$environment = getenv();
$environment['MYSQL_PWD'] = (string) $config['password'];
$process = proc_open($command, [0 => ['file', 'NUL', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
if (! is_resource($process)) {
    throw new RuntimeException('No se pudo iniciar mysqldump; no se modificó MySQL.');
}
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
if (proc_close($process) !== 0 || ! is_file($backup) || filesize($backup) < 1000) {
    throw new RuntimeException('Falló el respaldo; no se modificó MySQL: '.trim($stderr ?: $stdout));
}
$backupHash = hash_file('sha256', $backup);
$dump = file_get_contents($backup);
if ($dump === false || ! str_contains($dump, 'CREATE TABLE `services`') || ! str_contains($dump, 'INSERT INTO `services`')
    || preg_match('/^\s*(CREATE\s+DATABASE|USE\s+`?wbalance_db)/mi', $dump)) {
    throw new RuntimeException('El respaldo no supera la verificación de estructura; no se modificó MySQL.');
}
unset($dump);

$manifest = [
    'database' => $database,
    'created_at' => (new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))->format(DATE_ATOM),
    'backup' => $backup,
    'backup_bytes' => filesize($backup),
    'backup_sha256' => $backupHash,
    'backup_verified' => true,
    'status' => 'backed_up',
    'before' => inventory($pdo),
];
$manifestPath = $directory.'/manifest.json';
file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
if (hash_file('sha256', $backup) !== $backupHash) {
    throw new RuntimeException('Cambió la huella del respaldo; no se modificó MySQL.');
}

$pdo->beginTransaction();
try {
    $locked = assertCatalog($pdo, $targets);
    if ($locked !== $before) {
        throw new RuntimeException('El catálogo cambió durante el respaldo.');
    }
    $withinBefore = inventory($pdo);
    $clauses = [];
    foreach ($targets as $id => $code) {
        $clauses[] = '(id = '.(int) $id.' AND code = '.$pdo->quote($code).')';
    }
    $sql = "UPDATE services SET tax_display = 'plus_iva' WHERE price_type = 'fixed' AND tax_display = 'pending' AND (".implode(' OR ', $clauses).')';
    $updated = $pdo->exec($sql);
    if ($updated !== 9) {
        throw new RuntimeException("Se esperaban 9 filas actualizadas; se obtuvieron {$updated}.");
    }
    $expected = $locked;
    foreach ($expected as &$item) {
        if (isset($targets[(int) $item['id']])) {
            $item['tax_display'] = 'plus_iva';
        }
    }
    unset($item);
    $actual = rows($pdo, 'SELECT * FROM services ORDER BY id');
    if ($actual !== $expected) {
        throw new RuntimeException('Una columna distinta de tax_display cambió en services.');
    }
    $withinAfter = inventory($pdo);
    unset($withinBefore['services'], $withinAfter['services']);
    if ($withinBefore !== $withinAfter) {
        throw new RuntimeException('Cambió una tabla distinta de services.');
    }
    $pdo->commit();
} catch (Throwable $error) {
    $pdo->rollBack();
    $manifest['status'] = 'rolled_back';
    $manifest['error'] = $error->getMessage();
    file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    throw $error;
}

$confirmed = rows($pdo, 'SELECT * FROM services ORDER BY id');
if ($confirmed !== $expected || hash_file('sha256', $backup) !== $backupHash) {
    throw new RuntimeException('La verificación posterior al COMMIT falló; se conserva el respaldo.');
}
$manifest['status'] = 'verified';
$manifest['updated_rows'] = 9;
$manifest['after_services_sha256'] = hash('sha256', serialize($confirmed));
$manifest['other_tables_unchanged'] = true;
file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
echo json_encode([
    'database' => $database,
    'updated_rows' => 9,
    'fixed_plus_iva' => count(array_filter($confirmed, fn ($item) => $item['price_type'] === 'fixed' && $item['tax_display'] === 'plus_iva')),
    'backup' => $backup,
    'backup_bytes' => filesize($backup),
    'backup_sha256' => $backupHash,
    'other_tables_unchanged' => true,
    'manifest' => $manifestPath,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
