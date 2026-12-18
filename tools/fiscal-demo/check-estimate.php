<?php

// Run the Stage 3B engine against a disposable, explicitly isolated demo SQLite.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__.'/Runtime.php';
require __DIR__.'/Notice.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Models\FiscalCapture;
use App\Models\User;
use App\Services\FiscalEstimateService;
use App\Support\SimplifiedFiscalForm;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use WBalance\FiscalDemo\Runtime;

putenv('WBALANCE_FISCAL_DEMO_INSTANCE=qa-'.bin2hex(random_bytes(6)));

try {
    $settings = Runtime::prepare(0);
    putenv('WBALANCE_FISCAL_DEMO_TOKEN='.$settings['token']);
    $app = Runtime::application($settings);
    $app->make(Kernel::class)->bootstrap();
    Runtime::initialize($app);
    Runtime::assertDatabase();
    if (! DB::getSchemaBuilder()->hasTable('fiscal_estimates')) {
        throw new RuntimeException('La demostración no instaló la tabla de estimaciones en SQLite.');
    }

    $user = User::where('email', 'cliente@demo.invalid')->firstOrFail();
    $capture = $user->fiscalCaptures()->create([]);
    $capture->form_version = 2;
    $capture->status = FiscalCapture::READY;
    $capture->save();
    $capture->employers()->create([
        'position' => 1, 'annual_gross_income' => '300000.00', 'isr_withheld' => '40000.00',
        'annual_bonus' => '10000.00', 'vacation_premium' => '3000.00',
    ]);
    $capture->employers()->create([
        'position' => 2, 'annual_gross_income' => '200000.00', 'isr_withheld' => '40000.00',
        'annual_bonus' => '10000.00', 'vacation_premium' => '3000.00',
    ]);
    foreach (SimplifiedFiscalForm::CATEGORIES as $category => $label) {
        $capture->deductions()->create(['category' => $category, 'amount' => '0.00']);
    }

    $service = app(FiscalEstimateService::class);
    $estimate = $service->generate($user, $capture->id);
    $repeated = $service->generate($user, $capture->id);
    if ($estimate->id !== $repeated->id || DB::table('fiscal_estimates')->count() !== 1) {
        throw new RuntimeException('Falló la idempotencia de la estimación aislada.');
    }

    echo json_encode([
        'database' => DB::connection()->getDriverName(),
        'version' => $estimate->calculation_version,
        'gross' => $estimate->result_snapshot['income']['gross'],
        'taxable_scenario' => $estimate->result_snapshot['income']['taxable_scenario'],
        'annual_tax' => $estimate->result_snapshot['tax']['annual_tax'],
        'withheld' => $estimate->result_snapshot['income']['isr_withheld'],
        'balance' => $estimate->result_snapshot['balance'],
        'warnings' => array_column($estimate->warnings, 'code'),
        'idempotent' => true,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    if (isset($app)) {
        DB::purge();
    }
    $process = proc_open([PHP_BINARY, __DIR__.'/console.php', 'clean'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes,
        Runtime::root(), options: ['bypass_shell' => true]);
    if (! is_resource($process)) {
        throw new RuntimeException('No se pudo iniciar la limpieza del SQLite de prueba.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('No se pudo limpiar el SQLite de prueba: '.$stdout.$stderr);
    }
}
