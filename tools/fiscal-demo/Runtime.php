<?php

namespace WBalance\FiscalDemo;

use App\Http\Middleware\EnsureRole;
use App\Models\Role;
use App\Models\User;
use App\Services\FiscalCaptureAccess;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Only loaded by the explicit CLI launcher/router; never by the normal application. */
final class Runtime
{
    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function directory(): string
    {
        // The automated checker gets a separate namespace, never an arbitrary database path.
        $instance = getenv('WBALANCE_FISCAL_DEMO_INSTANCE') ?: '';
        if ($instance !== '' && ! preg_match('/^qa-[a-f0-9]{12}$/D', $instance)) {
            throw new RuntimeException('Identificador de prueba aislada inválido.');
        }

        return rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'wbalance-fiscal-demo-'.substr(hash('sha256', self::root()), 0, 12).($instance === '' ? '' : '-'.$instance);
    }

    public static function prepare(int $port): array
    {
        foreach (['', '/sessions', '/views', '/cache', '/storage/logs', '/storage/framework'] as $suffix) {
            $path = self::directory().$suffix;
            if (! is_dir($path) && ! mkdir($path, 0700, true) && ! is_dir($path)) {
                throw new RuntimeException('No se pudo crear el directorio temporal de demostración.');
            }
        }
        // Rebuild only the isolated provider manifests after Composer changes; stale
        // manifests omit newly discovered packages such as the PDF renderer.
        foreach (['packages.php', 'services.php'] as $manifest) {
            $path = self::directory().'/cache/'.$manifest;
            if (is_file($path) && ! unlink($path)) {
                throw new RuntimeException('No se pudo actualizar el caché de proveedores de la demostración.');
            }
        }
        $file = self::directory().'/runtime.json';
        $settings = is_file($file) ? json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [
            'project' => self::root(), 'key' => 'base64:'.base64_encode(random_bytes(32)),
            'cookie' => 'wbalance_fiscal_demo_'.bin2hex(random_bytes(6)),
        ];
        if (($settings['project'] ?? null) !== self::root()) {
            throw new RuntimeException('El directorio temporal pertenece a otro proyecto.');
        }
        $settings['port'] = $port;
        $settings['token'] = bin2hex(random_bytes(32));
        file_put_contents($file, json_encode($settings, JSON_THROW_ON_ERROR), LOCK_EX);
        if (! is_file(self::directory().'/demo.sqlite')) {
            touch(self::directory().'/demo.sqlite');
        }

        return $settings;
    }

    public static function application(array $settings): Application
    {
        if (! in_array(PHP_SAPI, ['cli', 'cli-server'], true)
            || ($settings['project'] ?? null) !== self::root()
            || ! hash_equals($settings['token'] ?? '', getenv('WBALANCE_FISCAL_DEMO_TOKEN') ?: 'missing')) {
            throw new RuntimeException('El entorno aislado debe iniciarse mediante su lanzador CLI.');
        }
        // Do not read .env, nor reuse any application/config/route/service cache.
        foreach ([
            'APP_ENV' => 'local', 'APP_DEBUG' => 'false', 'APP_KEY' => $settings['key'],
            'APP_CONFIG_CACHE' => self::directory().'/cache/config.php',
            'APP_ROUTES_CACHE' => self::directory().'/cache/routes.php',
            'APP_SERVICES_CACHE' => self::directory().'/cache/services.php',
            'APP_PACKAGES_CACHE' => self::directory().'/cache/packages.php',
            'APP_EVENTS_CACHE' => self::directory().'/cache/events.php',
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => self::directory().'/demo.sqlite', 'DB_URL' => '',
        ] as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
        $app = Application::configure(basePath: self::root())
            ->withRouting(web: __DIR__.'/routes.php')
            ->withMiddleware(function (Middleware $middleware): void {
                $middleware->alias(['role' => EnsureRole::class]);
                $middleware->redirectGuestsTo(fn () => route('login'));
            })
            ->withExceptions(function (Exceptions $exceptions): void {
                $exceptions->dontFlash(['*']);
            })->create();
        // Laravel's default absolute cache prefixes do not include Windows drive letters.
        $app->addAbsoluteCachePathPrefix(substr(self::directory(), 0, 3));
        $app->useStoragePath(self::directory().'/storage');
        $app->useEnvironmentPath(self::directory());
        $app->loadEnvironmentFrom('.env-not-used');
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($settings): void {
            $app['config']->set([
                'app.env' => 'local', 'app.debug' => false, 'app.key' => $settings['key'],
                'app.url' => 'http://127.0.0.1:'.$settings['port'],
                'database.default' => 'fiscal_demo',
                // No MySQL connection is available in this process.
                'database.connections' => ['fiscal_demo' => [
                    'driver' => 'sqlite', 'database' => self::directory().'/demo.sqlite',
                    'url' => null, 'prefix' => '', 'foreign_key_constraints' => true,
                ]],
                'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'sync',
                'broadcasting.default' => 'null', 'session.driver' => 'file',
                'session.files' => self::directory().'/sessions', 'session.cookie' => $settings['cookie'],
                'session.domain' => null, 'session.secure' => false, 'session.same_site' => 'strict',
                'session.http_only' => true, 'session.path' => '/', 'session.encrypt' => true,
                'auth.defaults.guard' => 'web', 'auth.providers.users.model' => User::class,
                'view.compiled' => self::directory().'/views', 'logging.default' => 'single',
                'logging.channels.single.path' => self::directory().'/storage/logs/demo.log',
            ]);
        });
        $app->booted(function (Application $app): void {
            self::assertDatabase();
            $app['view']->addNamespace('fiscal-demo', __DIR__.'/views');
            $app->make(Vite::class)->useHotFile(self::directory().'/unused-vite-hot');
            // Same test double as the automated tests, scoped to this isolated container.
            $app->instance(FiscalCaptureAccess::class, new class extends FiscalCaptureAccess
            {
                public function allows(User $user): bool
                {
                    Runtime::assertDatabase();

                    return app()->environment('local') && $user->email === 'cliente@demo.invalid'
                        && $user->role?->name === Role::CLIENTE && $user->hasVerifiedEmail();
                }
            });
        });

        return $app;
    }

    public static function assertDatabase(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite'
            || DB::connection()->getDatabaseName() !== self::directory().'/demo.sqlite'
            || (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys !== 1) {
            throw new RuntimeException('Se rechazó una conexión fuera del SQLite de demostración.');
        }
    }

    public static function initialize(Application $app): void
    {
        $app->make(Kernel::class)->bootstrap();
        self::assertDatabase();
        if (! DB::getSchemaBuilder()->hasTable('fiscal_deductions')) {
            if (DB::getSchemaBuilder()->hasTable('users')) {
                throw new RuntimeException('SQLite incompleto. Detén y limpia la demostración antes de reintentar.');
            }
            DB::transaction(function (): void {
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
                    (require self::root().'/database/migrations/'.$migration)->up();
                }
                $role = Role::create(['name' => Role::CLIENTE]);
                $user = new User([
                    'name' => 'Cliente', 'last_name' => 'Demostración', 'email' => 'cliente@demo.invalid', 'phone' => '0000000000',
                    'password' => bin2hex(random_bytes(32)),
                ]);
                $user->role()->associate($role);
                $user->email_verified_at = now();
                $user->save();
            });
        }
        // Additive upgrade of this verified SQLite only. Preserve existing demo captures.
        if (! DB::getSchemaBuilder()->hasColumn('fiscal_captures', 'form_version')) {
            self::assertDatabase();
            $backup = self::directory().'/before-simplified-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.sqlite';
            $pdo = DB::connection()->getPdo();
            $pdo->exec('VACUUM INTO '.$pdo->quote($backup));
            DB::transaction(function (): void {
                self::assertDatabase();
                (require self::root().'/database/migrations/2026_11_03_000001_add_simplified_fiscal_capture_fields.php')->up();
            });
        }
        if (! DB::getSchemaBuilder()->hasTable('fiscal_estimates')) {
            self::assertDatabase();
            $backup = self::directory().'/before-estimates-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.sqlite';
            $pdo = DB::connection()->getPdo();
            $pdo->exec('VACUUM INTO '.$pdo->quote($backup));
            DB::transaction(function (): void {
                self::assertDatabase();
                (require self::root().'/database/migrations/2026_12_14_000001_create_fiscal_estimates_table.php')->up();
            });
        }
    }
}
