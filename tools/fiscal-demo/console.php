<?php

// This file is not an application command and is not under public/.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__.'/Runtime.php';
require __DIR__.'/Notice.php';

use WBalance\FiscalDemo\Runtime;

try {
    $action = $argv[1] ?? 'serve';
    if (! in_array($action, ['serve', 'stop', 'clean'], true)) {
        throw new RuntimeException('Uso: php tools/fiscal-demo/console.php [serve --port=8077|stop|clean]');
    }
    $port = 8077;
    if (isset($argv[2])) {
        if (! preg_match('/^--port=(\d{4,5})$/D', $argv[2], $match) || (int) $match[1] > 65535 || (int) $match[1] < 1024) {
            throw new RuntimeException('El puerto debe estar entre 1024 y 65535.');
        }
        $port = (int) $match[1];
    }
    $directory = Runtime::directory();
    if (! is_dir($directory) && in_array($action, ['stop', 'clean'], true)) {
        echo "No hay datos de demostración que limpiar.\n";
        exit(0);
    }
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    $lock = fopen($directory.'/server.lock', 'c');
    if ($action === 'stop') {
        if (flock($lock, LOCK_EX | LOCK_NB)) {
            echo "La demostración ya está detenida.\n";
            exit(0);
        }
        $settings = json_decode(file_get_contents($directory.'/runtime.json'), true, flags: JSON_THROW_ON_ERROR);
        if (($settings['project'] ?? null) !== Runtime::root()) {
            throw new RuntimeException('El directorio temporal pertenece a otro proyecto.');
        }
        file_put_contents($directory.'/stop.request', 'stop', LOCK_EX);
        for ($attempt = 0; $attempt < 50; $attempt++) {
            usleep(100000);
            if (flock($lock, LOCK_EX | LOCK_NB)) {
                echo "Servidor detenido. Los borradores se conservan hasta ejecutar -Clean.\n";
                exit(0);
            }
        }
        throw new RuntimeException('No se pudo detener el servidor. Revisa su terminal.');
    }
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('La demostración sigue en ejecución. Detén el servidor con Ctrl+C antes de continuar.');
    }
    if ($action === 'clean') {
        $settings = json_decode(file_get_contents($directory.'/runtime.json'), true, flags: JSON_THROW_ON_ERROR);
        $expected = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.basename($directory);
        if (realpath($directory) !== $expected || ($settings['project'] ?? null) !== Runtime::root()) {
            throw new RuntimeException('Se rechazó limpiar un destino fuera del directorio temporal esperado.');
        }
        $probe = @stream_socket_client('tcp://127.0.0.1:'.$settings['port'], $errorCode, $error, 1);
        if ($probe !== false) {
            fclose($probe);
            throw new RuntimeException('El puerto de la demostración sigue en uso. Detén el servidor antes de limpiar.');
        }
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        // Validate all resolved targets before deleting anything, including Windows junctions.
        foreach ($items as $item) {
            if ($item->isLink() || ! str_starts_with($item->getRealPath(), realpath($directory).DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('Se rechazó un enlace o destino fuera del directorio temporal.');
            }
        }
        foreach ($items as $item) {
            if ($item->getPathname() === $directory.DIRECTORY_SEPARATOR.'server.lock') {
                continue;
            }
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        flock($lock, LOCK_UN);
        fclose($lock);
        unlink($directory.'/server.lock');
        rmdir($directory);
        echo "Datos ficticios, sesiones y archivos temporales eliminados. MySQL no fue utilizado.\n";
        exit(0);
    }
    if (PHP_VERSION_ID < 80200 || ! extension_loaded('pdo_sqlite')) {
        throw new RuntimeException('Se requiere PHP >= 8.2 con pdo_sqlite.');
    }
    if (! is_file(Runtime::root().'/public/build/manifest.json')) {
        throw new RuntimeException('Faltan los assets. Ejecuta npm.cmd run build desde el proyecto.');
    }
    $probe = @stream_socket_server('tcp://127.0.0.1:'.$port, $errorCode, $error);
    if ($probe === false) {
        throw new RuntimeException('El puerto '.$port.' está ocupado. Usa -Port con otro puerto local.');
    }
    fclose($probe);
    $settings = Runtime::prepare($port);
    if (is_file($directory.'/stop.request')) {
        unlink($directory.'/stop.request');
    }
    putenv('WBALANCE_FISCAL_DEMO_TOKEN='.$settings['token']);
    require Runtime::root().'/vendor/autoload.php';
    Runtime::initialize(Runtime::application($settings));
    echo "\nWBalance: DEMOSTRACIÓN LOCAL, solo datos ficticios.\n";
    echo 'Abrir: http://127.0.0.1:'.$port."\n";
    echo 'SQLite: '.$directory."/demo.sqlite\n";
    echo "Entrar con el botón de cliente ficticio, sin contraseña.\n";
    echo "Ctrl+C para detener, o ejecuta el lanzador con -Stop en otra terminal.\n";
    echo "Los borradores se conservan hasta ejecutar -Clean.\n\n";
    $server = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', Runtime::root().'/public', __DIR__.'/router.php'], [STDIN, STDOUT, STDERR], $pipes, Runtime::root(), options: ['bypass_shell' => true]);
    if (! is_resource($server)) {
        throw new RuntimeException('No se pudo iniciar el servidor local.');
    }
    echo 'Servidor PHP PID: '.proc_get_status($server)['pid']."\n";
    register_shutdown_function(function () use (&$server): void {
        if (is_resource($server)) {
            proc_terminate($server);
        }
    });
    if (function_exists('sapi_windows_set_ctrl_handler')) {
        sapi_windows_set_ctrl_handler(function () use (&$server): bool {
            if (is_resource($server)) {
                proc_terminate($server);
            }

            return false;
        });
    }
    try {
        while (($status = proc_get_status($server))['running']) {
            if (is_file($directory.'/stop.request')) {
                unlink($directory.'/stop.request');
                proc_terminate($server);
                $stopped = true;
                break;
            }
            usleep(100000);
        }
        proc_close($server);
        $exitCode = ($stopped ?? false) ? 0 : max(0, $status['exitcode']);
    } finally {
        if (is_resource($server)) {
            proc_terminate($server);
        }
    }
    exit($exitCode);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Demostración: '.$exception->getMessage()."\n");
    exit(1);
}
