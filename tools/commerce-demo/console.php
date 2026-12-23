<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__.'/Runtime.php';
use WBalance\CommerceDemo\Runtime;

try {
    $port = 8078;
    if (isset($argv[1])) {
        if (! preg_match('/^--port=(\d{4,5})$/D', $argv[1], $match) || (int) $match[1] < 1024 || (int) $match[1] > 65535) {
            throw new RuntimeException('Uso: php tools/commerce-demo/console.php [--port=8078]');
        }
        $port = (int) $match[1];
    }
    if (PHP_VERSION_ID < 80200 || ! extension_loaded('pdo_sqlite')) {
        throw new RuntimeException('Se requiere PHP 8.2+ con pdo_sqlite.');
    }
    if (! is_file(Runtime::root().'/public/build/manifest.json')) {
        throw new RuntimeException('Primero compila los recursos con npm run build.');
    }
    $probe = @stream_socket_server('tcp://127.0.0.1:'.$port, $errorCode, $error);
    if ($probe === false) {
        throw new RuntimeException('Puerto ocupado: '.$port);
    }
    fclose($probe);
    $settings = Runtime::settings($port);
    putenv('WBALANCE_COMMERCE_DEMO_TOKEN='.$settings['token']);
    require Runtime::root().'/vendor/autoload.php';
    Runtime::initialize(Runtime::application($settings), $settings);
    echo "\nDemostración local aislada · datos bancarios ficticios · no realizar pagos.\n";
    echo 'URL: http://127.0.0.1:'.$port."/login\n";
    echo 'Cliente: cliente@demo.invalid / '.$settings['client_password']."\n";
    echo 'Administrador: administrador@demo.invalid / '.$settings['admin_password']."\n";
    echo 'SQLite: '.Runtime::directory()."/demo.sqlite\n";
    echo "Detén el servidor con Ctrl+C. Los datos de la demo permanecen aislados.\n\n";
    passthru(escapeshellarg(PHP_BINARY).' -S 127.0.0.1:'.$port.' -t '.escapeshellarg(Runtime::root().'/public').' '.escapeshellarg(__DIR__.'/router.php'), $exit);
    exit($exit);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Demo comercial: '.$exception->getMessage()."\n");
    exit(1);
}
