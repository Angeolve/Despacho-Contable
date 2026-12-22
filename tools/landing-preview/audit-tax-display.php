<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = DB::connection()->getDatabaseName();
if ($database !== 'wbalance_db') {
    fwrite(STDERR, "Conexión inesperada: {$database}\n");
    exit(1);
}

$rows = DB::table('services')
    ->select('id', 'code', 'price_type', 'base_price', 'tax_display', 'price_provisional')
    ->orderBy('id')
    ->get();

echo json_encode(['database' => $database, 'services' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
