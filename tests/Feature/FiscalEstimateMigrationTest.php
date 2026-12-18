<?php

namespace Tests\Feature;

use Database\Seeders\RoleSeeder;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class FiscalEstimateMigrationTest extends TestCase
{
    use UsesIsolatedDatabase;

    public function test_sqlite_relation_indexes_and_snapshot_columns(): void
    {
        $this->migrateIsolatedDatabase();
        $this->seed(RoleSeeder::class);
        (require database_path('migrations/2026_12_14_000001_create_fiscal_estimates_table.php'))->up();

        $columns = collect(Schema::getColumns('fiscal_estimates'))->pluck('name');
        foreach (['fiscal_capture_id', 'fiscal_year', 'calculation_version', 'input_hash',
            'input_snapshot', 'parameter_snapshot', 'result_snapshot', 'warnings',
            'calculation_status', 'generated_at'] as $column) {
            $this->assertContains($column, $columns);
        }
        $foreignKey = Schema::getForeignKeys('fiscal_estimates');
        $this->assertCount(1, $foreignKey);
        $this->assertSame('fiscal_captures', $foreignKey[0]['foreign_table']);
        $this->assertSame('restrict', strtolower($foreignKey[0]['on_delete']));
        $indexes = collect(Schema::getIndexes('fiscal_estimates'));
        $this->assertNotNull($indexes->first(fn (array $index) => $index['columns'] === ['fiscal_capture_id', 'generated_at']));
        $unique = $indexes->first(fn (array $index) => $index['columns'] === ['fiscal_capture_id', 'input_hash', 'calculation_version']);
        $this->assertNotNull($unique);
        $this->assertTrue($unique['unique']);
    }

    public function test_mysql_ddl_compiles_without_connecting_to_mysql(): void
    {
        $schema = Schema::getFacadeRoot();
        $mysql = new MySqlConnection(function () {
            throw new LogicException('No MySQL connection is allowed in this test.');
        }, 'isolated_sql_generation', '', ['charset' => 'utf8mb4', 'engine' => 'InnoDB']);
        try {
            Schema::swap($mysql->getSchemaBuilder());
            $queries = $mysql->pretend(fn () => (require database_path('migrations/2026_12_14_000001_create_fiscal_estimates_table.php'))->up());
        } finally {
            Schema::swap($schema);
        }
        $sql = implode("\n", array_column($queries, 'query'));
        $this->assertStringContainsString('create table `fiscal_estimates`', $sql);
        $this->assertStringContainsString('`input_snapshot` json not null', $sql);
        $this->assertStringContainsString('`result_snapshot` json not null', $sql);
        $this->assertStringContainsString('on delete restrict', $sql);
        $this->assertStringContainsString('fiscal_estimate_input_version_unique', $sql);
        $this->assertStringContainsString('engine = InnoDB', $sql);
        $this->assertStringNotContainsString('alter table `users`', $sql);
    }
}
