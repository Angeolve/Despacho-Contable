<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

trait UsesIsolatedDatabase
{
    protected function migrateIsolatedDatabase(): void
    {
        $this->assertTrue($this->app->runningUnitTests());
        config([
            'database.default' => 'wbalance_testing',
            'database.connections.wbalance_testing' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => true,
            ],
            'cache.default' => 'array',
        ]);
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);

        // Execute only on the verified in-memory connection, without Artisan migration commands.
        foreach ([
            'database/migrations/0001_01_01_000000_create_users_table.php',
            'database/migrations/2026_10_15_054134_create_roles_table.php',
            'database/migrations/2026_10_15_054215_add_role_id_to_users_table.php',
            'database/migrations/2026_10_15_073546_add_last_name_to_users_table.php',
            'database/migrations/2026_10_15_075825_add_privacy_acceptance_to_users_table.php',
            'database/migrations/2026_10_30_000001_create_fiscal_captures_table.php',
            'database/migrations/2026_10_30_000002_create_fiscal_employers_table.php',
            'database/migrations/2026_10_30_000003_create_fiscal_deductions_table.php',
            'database/migrations/2026_11_03_000001_add_simplified_fiscal_capture_fields.php',
        ] as $migration) {
            (require base_path($migration))->up();
        }
    }
}
