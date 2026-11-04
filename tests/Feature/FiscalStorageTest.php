<?php

namespace Tests\Feature;

use App\Models\FiscalCapture;
use App\Models\FiscalDeduction;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class FiscalStorageTest extends TestCase
{
    use UsesIsolatedDatabase;

    private const MIGRATIONS = [
        'database/migrations/2026_10_30_000001_create_fiscal_captures_table.php',
        'database/migrations/2026_10_30_000002_create_fiscal_employers_table.php',
        'database/migrations/2026_10_30_000003_create_fiscal_deductions_table.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateIsolatedDatabase();
        $this->seed(RoleSeeder::class);
        Notification::fake();
    }

    private function capture(?User $user = null): FiscalCapture
    {
        return ($user ?? User::factory()->create())->fiscalCaptures()->create([]);
    }

    public function test_records_have_their_expected_relationships_without_changing_user_attributes(): void
    {
        $user = User::factory()->create();
        $before = $user->fresh()->getAttributes();
        $capture = $this->capture($user);
        $employer = $capture->employers()->create(['position' => 1, 'taxable_income' => '450000.25']);
        $deduction = $capture->deductions()->create(['category' => 'medical', 'amount' => '2500.75']);

        $this->assertTrue($capture->user->is($user));
        $this->assertTrue($user->fiscalCaptures()->sole()->is($capture));
        $this->assertTrue($capture->employers()->sole()->is($employer));
        $this->assertTrue($capture->deductions()->sole()->is($deduction));
        $this->assertTrue($employer->fiscalCapture->is($capture));
        $this->assertTrue($deduction->fiscalCapture->is($capture));
        $this->assertSame($before, $user->fresh()->getAttributes());
        Notification::assertNothingSent();
    }

    public function test_one_user_can_have_multiple_captures_in_the_same_fiscal_year(): void
    {
        $user = User::factory()->create();
        $first = $this->capture($user);
        $second = $this->capture($user);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2025, $first->fiscal_year);
        $this->assertSame(2025, $second->fiscal_year);
        $this->assertSame(2, $user->fiscalCaptures()->count());
    }

    public function test_new_captures_snapshot_the_configured_year_without_relabeling_existing_drafts(): void
    {
        $capture = $this->capture();
        config(['fiscal.fiscal_year' => 2026]);
        $capture->update(['employer_count' => 2]);
        $next = $this->capture($capture->user);

        $this->assertSame(2025, $capture->fresh()->fiscal_year);
        $this->assertSame(2026, $next->fresh()->fiscal_year);
    }

    public function test_mass_assignment_cannot_choose_the_owner_year_status_or_record_identifiers(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $capture = $owner->fiscalCaptures()->create([
            'id' => 123456, 'user_id' => $other->id, 'fiscal_year' => 1990,
            'status' => 'ready', 'employer_count' => 1,
        ]);
        $capture->update(['user_id' => $other->id, 'fiscal_year' => 1991, 'status' => 'ready']);

        $this->assertNotSame(123456, $capture->id);
        $this->assertSame($owner->id, $capture->fresh()->user_id);
        $this->assertSame(2025, $capture->fresh()->fiscal_year);
        $this->assertSame('draft', $capture->fresh()->status);
    }

    public function test_child_creation_through_a_capture_ignores_untrusted_parent_identifiers(): void
    {
        $capture = $this->capture();
        $other = $this->capture();
        $employer = $capture->employers()->create(['fiscal_capture_id' => $other->id, 'position' => 1]);
        $deduction = $capture->deductions()->create(['fiscal_capture_id' => $other->id, 'category' => 'tuition']);
        $employer->update(['fiscal_capture_id' => $other->id]);
        $deduction->update(['fiscal_capture_id' => $other->id]);

        $this->assertSame($capture->id, $employer->fresh()->fiscal_capture_id);
        $this->assertSame($capture->id, $deduction->fresh()->fiscal_capture_id);
        $this->assertSame(0, $other->employers()->count());
        $this->assertSame(0, $other->deductions()->count());
    }

    public static function immutableRelationships(): array
    {
        return [['owner'], ['year'], ['employer'], ['deduction']];
    }

    #[DataProvider('immutableRelationships')]
    public function test_persisted_records_cannot_be_reassigned_even_through_relationship_save(string $target): void
    {
        $capture = $this->capture();
        $other = $this->capture();
        $employer = $capture->employers()->create(['position' => 1]);
        $deduction = $capture->deductions()->create(['category' => 'medical']);

        try {
            match ($target) {
                'owner' => $other->user->fiscalCaptures()->save($capture),
                'year' => $capture->forceFill(['fiscal_year' => 1990])->save(),
                'employer' => $other->employers()->save($employer),
                'deduction' => $other->deductions()->save($deduction),
            };
            $this->fail('Reassignment must be rejected.');
        } catch (LogicException) {
            $this->assertNotSame($other->user_id, $capture->fresh()->user_id);
            $this->assertSame(2025, $capture->fresh()->fiscal_year);
            $this->assertSame($capture->id, $employer->fresh()->fiscal_capture_id);
            $this->assertSame($capture->id, $deduction->fresh()->fiscal_capture_id);
        }
    }

    public function test_user_scoped_lookup_does_not_expose_another_clients_capture(): void
    {
        $capture = $this->capture();
        $other = $this->capture();
        $this->assertFalse($capture->user->fiscalCaptures()->whereKey($other->id)->exists());

        $this->expectException(ModelNotFoundException::class);
        $capture->user->fiscalCaptures()->findOrFail($other->id);
    }

    public function test_capture_scoped_lookup_excludes_other_captures_children(): void
    {
        $capture = $this->capture();
        $other = $this->capture();
        $employer = $other->employers()->create(['position' => 1]);
        $deduction = $other->deductions()->create(['category' => 'medical']);

        $this->assertFalse($capture->employers()->whereKey($employer->id)->exists());
        $this->assertFalse($capture->deductions()->whereKey($deduction->id)->exists());
    }

    public function test_incomplete_capture_employer_and_deduction_fields_preserve_null(): void
    {
        $capture = $this->capture()->fresh();
        foreach (['institution_type', 'employer_count', 'scope_confirmed', 'worked_full_year', 'simultaneous_employers', 'changed_employment', 'has_deductions'] as $field) {
            $this->assertNull($capture->{$field});
        }
        $employer = $capture->employers()->create(['position' => 1])->fresh();
        foreach (['label', 'taxable_income', 'exempt_income', 'isr_state', 'isr_withheld', 'subsidy_state', 'employment_subsidy'] as $field) {
            $this->assertNull($employer->{$field});
        }
        $deduction = $capture->deductions()->create(['category' => 'tuition'])->fresh();
        foreach (['amount', 'education_level', 'beneficiary_reference'] as $field) {
            $this->assertNull($deduction->{$field});
        }
    }

    public function test_unanswered_labor_questions_remain_distinct_from_false(): void
    {
        $capture = $this->capture();
        $capture->update(['worked_full_year' => false, 'simultaneous_employers' => true, 'has_deductions' => false]);
        $capture->refresh();

        $this->assertFalse($capture->worked_full_year);
        $this->assertTrue($capture->simultaneous_employers);
        $this->assertFalse($capture->has_deductions);
        $this->assertNull($capture->changed_employment);
    }

    public function test_draft_default_and_ready_can_be_stored_without_finalization_logic(): void
    {
        $capture = $this->capture();
        $this->assertSame(FiscalCapture::DRAFT, $capture->fresh()->status);
        $capture->status = FiscalCapture::READY;
        $capture->save();
        $this->assertSame(FiscalCapture::READY, $capture->fresh()->status);
        $this->assertNull($capture->fresh()->scope_confirmed);
        $capture->status = FiscalCapture::DRAFT;
        $capture->save();
        $this->assertSame(FiscalCapture::DRAFT, $capture->fresh()->status);

        $id = DB::table('fiscal_captures')->insertGetId(['user_id' => $capture->user_id, 'fiscal_year' => 2025]);
        $this->assertSame('draft', FiscalCapture::findOrFail($id)->status);
    }

    public function test_zero_unknown_not_applicable_and_unanswered_retention_values_are_distinct(): void
    {
        $capture = $this->capture();
        $zero = $capture->employers()->create(['position' => 1, 'isr_state' => 'known', 'isr_withheld' => '0.00', 'subsidy_state' => 'known', 'employment_subsidy' => '0.00'])->fresh();
        $unknown = $capture->employers()->create(['position' => 2, 'isr_state' => 'unknown', 'subsidy_state' => 'unknown'])->fresh();
        $notApplicable = $capture->employers()->create(['position' => 3, 'subsidy_state' => 'not_applicable'])->fresh();
        $unanswered = $capture->employers()->create(['position' => 4])->fresh();

        $this->assertSame('known', $zero->isr_state);
        $this->assertSame('0.00', $zero->isr_withheld);
        $this->assertSame('known', $zero->subsidy_state);
        $this->assertSame('0.00', $zero->employment_subsidy);
        $this->assertSame('unknown', $unknown->isr_state);
        $this->assertSame('unknown', $unknown->subsidy_state);
        $this->assertNull($unknown->isr_withheld);
        $this->assertNull($unknown->employment_subsidy);
        $this->assertSame('not_applicable', $notApplicable->subsidy_state);
        $this->assertNull($notApplicable->employment_subsidy);
        $this->assertNull($unanswered->isr_state);
        $this->assertNull($unanswered->subsidy_state);
    }

    public static function moneyValues(): array
    {
        return [['0.00'], ['0.01'], ['123456.78'], ['999999999999.99']];
    }

    #[DataProvider('moneyValues')]
    public function test_monetary_casts_round_trip_two_decimal_strings(string $amount): void
    {
        $capture = $this->capture();
        $employer = $capture->employers()->create([
            'position' => 1, 'taxable_income' => $amount, 'exempt_income' => $amount,
            'isr_state' => 'known', 'isr_withheld' => $amount,
            'subsidy_state' => 'known', 'employment_subsidy' => $amount,
        ])->fresh();
        foreach (['taxable_income', 'exempt_income', 'isr_withheld', 'employment_subsidy'] as $field) {
            $this->assertSame($amount, $employer->{$field});
        }
        $this->assertSame($amount, $capture->deductions()->create(['category' => 'medical', 'amount' => $amount])->fresh()->amount);
    }

    public static function deductionCategories(): array
    {
        return array_map(fn (string $category) => [$category], FiscalDeduction::CATEGORIES);
    }

    #[DataProvider('deductionCategories')]
    public function test_each_approved_deduction_category_can_be_stored(string $category): void
    {
        $deduction = $this->capture()->deductions()->create(['category' => $category, 'amount' => '100.00']);
        $this->assertSame($category, $deduction->fresh()->category);
    }

    public function test_tuition_can_group_levels_by_a_simple_beneficiary_reference(): void
    {
        $capture = $this->capture();
        foreach (['primary', 'secondary'] as $level) {
            $capture->deductions()->create([
                'category' => 'tuition', 'amount' => '1500.00',
                'education_level' => $level, 'beneficiary_reference' => 'Beneficiario 1',
            ]);
        }
        $this->assertSame(2, $capture->deductions()->where('beneficiary_reference', 'Beneficiario 1')->count());
        $this->assertFalse(Schema::hasTable('fiscal_beneficiaries'));
    }

    public static function invalidCatalogValues(): array
    {
        return [
            'capture status' => ['fiscal_captures', 'status', 'calculated'],
            'institution' => ['fiscal_captures', 'institution_type', 'other'],
            'ISR state' => ['fiscal_employers', 'isr_state', 'not_applicable'],
            'subsidy state' => ['fiscal_employers', 'subsidy_state', 'active'],
            'deduction category' => ['fiscal_deductions', 'category', 'other'],
        ];
    }

    #[DataProvider('invalidCatalogValues')]
    public function test_database_rejects_values_outside_the_approved_catalogs(string $table, string $field, string $invalid): void
    {
        $capture = $this->capture();
        $attributes = match ($table) {
            'fiscal_captures' => ['user_id' => $capture->user_id, 'fiscal_year' => 2025],
            'fiscal_employers' => ['fiscal_capture_id' => $capture->id, 'position' => 1],
            'fiscal_deductions' => ['fiscal_capture_id' => $capture->id, 'category' => 'medical'],
        };
        $this->expectException(QueryException::class);
        DB::table($table)->insert([...$attributes, $field => $invalid]);
    }

    public static function requiredParents(): array
    {
        return [
            ['fiscal_captures', 'user_id', ['fiscal_year' => 2025]],
            ['fiscal_employers', 'fiscal_capture_id', ['position' => 1]],
            ['fiscal_deductions', 'fiscal_capture_id', ['category' => 'medical']],
        ];
    }

    #[DataProvider('requiredParents')]
    public function test_database_rejects_nonexistent_parent_records(string $table, string $foreignKey, array $attributes): void
    {
        $this->expectException(QueryException::class);
        DB::table($table)->insert([...$attributes, $foreignKey => 999999]);
    }

    #[DataProvider('requiredParents')]
    public function test_database_rejects_missing_parent_identifiers(string $table, string $foreignKey, array $attributes): void
    {
        $this->expectException(QueryException::class);
        DB::table($table)->insert([...$attributes, $foreignKey => null]);
    }

    public function test_employer_positions_are_unique_within_each_capture(): void
    {
        $capture = $this->capture();
        $capture->employers()->create(['position' => 1]);
        $this->capture()->employers()->create(['position' => 1]);

        $this->expectException(QueryException::class);
        $capture->employers()->create(['position' => 1]);
    }

    public function test_users_with_fiscal_captures_cannot_be_deleted_accidentally(): void
    {
        $capture = $this->capture();
        $this->expectException(QueryException::class);
        $capture->user->delete();
    }

    public static function childTypes(): array
    {
        return [['employers', ['position' => 1]], ['deductions', ['category' => 'medical']]];
    }

    #[DataProvider('childTypes')]
    public function test_captures_with_children_cannot_be_deleted_accidentally(string $relation, array $attributes): void
    {
        $capture = $this->capture();
        $capture->{$relation}()->create($attributes);
        $this->expectException(QueryException::class);
        $capture->delete();
    }

    public function test_expected_indexes_and_foreign_keys_exist(): void
    {
        foreach ([
            ['fiscal_captures', ['user_id', 'fiscal_year', 'status'], false, 'users'],
            ['fiscal_employers', ['fiscal_capture_id', 'position'], true, 'fiscal_captures'],
            ['fiscal_deductions', ['fiscal_capture_id', 'category'], false, 'fiscal_captures'],
        ] as [$table, $columns, $unique, $parent]) {
            $indexes = collect(Schema::getIndexes($table));
            $index = $indexes->first(fn (array $index) => $index['columns'] === $columns);
            $this->assertNotNull($index);
            $this->assertSame($unique, $index['unique']);
            $foreignKeys = Schema::getForeignKeys($table);
            $this->assertCount(1, $foreignKeys);
            $this->assertSame($parent, $foreignKeys[0]['foreign_table']);
            $this->assertSame('restrict', strtolower($foreignKeys[0]['on_delete']));
        }
    }

    public function test_operational_limits_are_configuration_not_database_row_limits(): void
    {
        $this->assertSame(10, config('fiscal.max_employers'));
        $this->assertSame(50, config('fiscal.max_deductions'));
        $capture = $this->capture();
        for ($position = 1; $position <= 11; $position++) {
            $capture->employers()->create(['position' => $position]);
        }
        for ($position = 1; $position <= 51; $position++) {
            $capture->deductions()->create(['category' => 'medical']);
        }
        $this->assertSame(11, $capture->employers()->count());
        $this->assertSame(51, $capture->deductions()->count());
    }

    public function test_mysql_ddl_declares_exact_decimals_and_foreign_keys_without_connecting_to_mysql(): void
    {
        $schema = Schema::getFacadeRoot();
        $mysql = new MySqlConnection(function () {
            throw new LogicException('MySQL access is prohibited in this test.');
        }, 'isolated_sql_generation', '', ['charset' => 'utf8mb4', 'engine' => 'InnoDB']);
        try {
            Schema::swap($mysql->getSchemaBuilder());
            $queries = $mysql->pretend(function (): void {
                foreach (self::MIGRATIONS as $migration) {
                    (require base_path($migration))->up();
                }
            });
        } finally {
            Schema::swap($schema);
        }
        $sql = implode("\n", array_column($queries, 'query'));
        foreach (['taxable_income', 'exempt_income', 'isr_withheld', 'employment_subsidy', 'amount'] as $field) {
            $this->assertStringContainsString('`'.$field.'` decimal(14, 2) null', $sql);
        }
        $this->assertSame(3, substr_count($sql, 'on delete restrict'));
        $this->assertSame(3, substr_count($sql, 'engine = InnoDB'));
    }

    public function test_new_migrations_can_be_reversed_and_reapplied_without_touching_users(): void
    {
        $user = User::factory()->create();
        $before = $user->fresh()->getAttributes();
        foreach (array_reverse(self::MIGRATIONS) as $migration) {
            (require base_path($migration))->down();
        }
        foreach (['fiscal_captures', 'fiscal_employers', 'fiscal_deductions'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertSame($before, $user->fresh()->getAttributes());
        foreach (self::MIGRATIONS as $migration) {
            (require base_path($migration))->up();
        }
        $this->assertSame(2025, $this->capture($user)->fresh()->fiscal_year);
        $this->assertSame($before, $user->fresh()->getAttributes());
    }
}
