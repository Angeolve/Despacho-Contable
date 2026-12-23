<?php

namespace WBalance\CommerceDemo;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class Runtime
{
    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function directory(): string
    {
        return rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'wbalance-commerce-demo-'.substr(hash('sha256', self::root()), 0, 12);
    }

    public static function settings(int $port): array
    {
        $dir = self::directory();
        foreach (['', '/sessions', '/views', '/cache', '/storage/logs', '/receipts'] as $suffix) {
            if (! is_dir($dir.$suffix) && ! mkdir($dir.$suffix, 0700, true)) {
                throw new RuntimeException('No se pudo crear el directorio aislado.');
            }
        }
        $path = $dir.'/runtime.json';
        $settings = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [
            'project' => self::root(), 'key' => 'base64:'.base64_encode(random_bytes(32)),
            'client_password' => bin2hex(random_bytes(8)), 'admin_password' => bin2hex(random_bytes(8)),
            'cookie' => 'wbalance_commerce_demo_'.bin2hex(random_bytes(6)),
        ];
        if (($settings['project'] ?? '') !== self::root()) {
            throw new RuntimeException('La demo pertenece a otro proyecto.');
        }
        $settings['port'] = $port;
        $settings['token'] = bin2hex(random_bytes(32));
        file_put_contents($path, json_encode($settings, JSON_THROW_ON_ERROR), LOCK_EX);
        if (! is_file($dir.'/demo.sqlite')) {
            touch($dir.'/demo.sqlite');
        }

        return $settings;
    }

    public static function application(array $settings): Application
    {
        if (! in_array(PHP_SAPI, ['cli', 'cli-server'], true)
            || ($settings['project'] ?? '') !== self::root()
            || ! hash_equals($settings['token'] ?? '', getenv('WBALANCE_COMMERCE_DEMO_TOKEN') ?: 'missing')) {
            throw new RuntimeException('La demo solo puede iniciarse con su lanzador local.');
        }
        $dir = self::directory();
        foreach (['APP_ENV' => 'local', 'APP_DEBUG' => 'false', 'APP_KEY' => $settings['key'],
            'APP_CONFIG_CACHE' => $dir.'/cache/config.php', 'APP_ROUTES_CACHE' => $dir.'/cache/routes.php',
            'APP_SERVICES_CACHE' => $dir.'/cache/services.php', 'APP_PACKAGES_CACHE' => $dir.'/cache/packages.php',
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $dir.'/demo.sqlite', 'DB_URL' => '',
        ] as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
        $app = require self::root().'/bootstrap/app.php';
        $app->addAbsoluteCachePathPrefix(substr($dir, 0, 3));
        $app->useStoragePath($dir.'/storage');
        $app->useEnvironmentPath($dir);
        $app->loadEnvironmentFrom('.env-not-used');
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($settings, $dir): void {
            $app['config']->set([
                'app.env' => 'local', 'app.debug' => false, 'app.key' => $settings['key'],
                'app.url' => 'http://127.0.0.1:'.$settings['port'],
                'database.default' => 'commerce_demo',
                'database.connections' => ['commerce_demo' => [
                    'driver' => 'sqlite', 'database' => $dir.'/demo.sqlite', 'url' => null,
                    'prefix' => '', 'foreign_key_constraints' => true,
                ]],
                'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'sync',
                'session.driver' => 'file', 'session.files' => $dir.'/sessions',
                'session.cookie' => $settings['cookie'], 'session.domain' => null,
                'session.secure' => false, 'session.same_site' => 'strict', 'session.encrypt' => true,
                'session.http_only' => true,
                'view.compiled' => $dir.'/views', 'logging.default' => 'single',
                'logging.channels.single.path' => $dir.'/storage/logs/demo.log',
                'filesystems.disks.payment_receipts.root' => $dir.'/receipts',
                'commerce.enabled' => false, 'commerce.prices_approved' => false,
                'commerce.bank_verified' => false, 'commerce.local_demo_enabled' => true,
                'commerce.local_demo_client_id' => 1,
                'commerce.bank' => [
                    'name' => 'Banco ficticio', 'beneficiary' => 'Persona ficticia',
                    'account' => '00000000', 'clabe' => '000000000000000000',
                ],
                'fiscal.local_test_enabled' => false,
            ]);
        });
        $app->booted(function (Application $app) use ($dir): void {
            self::assertDatabase();
            $app->make(Vite::class)->useHotFile($dir.'/unused-vite-hot');
        });

        return $app;
    }

    public static function assertDatabase(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite'
            || DB::connection()->getDatabaseName() !== self::directory().'/demo.sqlite'
            || (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys !== 1) {
            throw new RuntimeException('Se rechazó una conexión fuera del SQLite aislado.');
        }
    }

    public static function initialize(Application $app, array $settings): void
    {
        $app->make(Kernel::class)->bootstrap();
        self::assertDatabase();
        if (DB::getSchemaBuilder()->hasTable('service_contracts')) {
            if (! DB::getSchemaBuilder()->hasTable('payment_receipts')) {
                (require self::root().'/database/migrations/2026_12_22_000001_add_payment_reviews_to_service_contracts.php')->up();
            }
            return;
        }
        if (DB::getSchemaBuilder()->hasTable('users')) {
            throw new RuntimeException('SQLite incompleto; conserva y revisa la demo antes de continuar.');
        }
        DB::transaction(function () use ($settings): void {
            self::assertDatabase();
            foreach ([
                '0001_01_01_000000_create_users_table.php',
                '2026_10_15_054134_create_roles_table.php',
                '2026_10_15_054215_add_role_id_to_users_table.php',
                '2026_10_15_073546_add_last_name_to_users_table.php',
                '2026_10_15_075825_add_privacy_acceptance_to_users_table.php',
                '2026_12_21_000001_create_services_table.php',
                '2026_12_21_000002_create_service_contracts_table.php',
                '2026_12_22_000001_add_payment_reviews_to_service_contracts.php',
            ] as $migration) {
                (require self::root().'/database/migrations/'.$migration)->up();
            }
            app(RoleSeeder::class)->run();
            app(CatalogSeeder::class)->run();
            foreach ([['cliente@demo.invalid', Role::CLIENTE, $settings['client_password']],
                ['administrador@demo.invalid', Role::ADMINISTRADOR, $settings['admin_password']]] as [$email, $role, $password]) {
                $user = new User([
                    'name' => $role === Role::CLIENTE ? 'Cliente' : 'Administrador',
                    'last_name' => 'Demostración', 'email' => $email, 'phone' => $role === Role::CLIENTE ? '0000000000' : '0000000001',
                    'password' => $password,
                ]);
                $user->role()->associate(Role::where('name', $role)->sole());
                $user->email_verified_at = now();
                $user->save();
            }
        });
    }
}
