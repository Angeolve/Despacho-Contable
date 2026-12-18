<?php

namespace Tests\Feature;

use App\Models\FiscalCapture;
use App\Models\Role;
use App\Models\User;
use App\Services\FiscalCaptureAccess;
use App\Services\FiscalCaptureService;
use App\Services\SimplifiedFiscalCaptureService;
use App\Support\SimplifiedFiscalForm as Form;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RegistersFiscalCaptureRoutes;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class SimplifiedFiscalCaptureTest extends TestCase
{
    use RegistersFiscalCaptureRoutes, UsesIsolatedDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateIsolatedDatabase();
        $this->seed(RoleSeeder::class);
        Notification::fake();
        $this->registerFiscalCaptureRoutes();
    }

    private function client(): User
    {
        $this->app->instance(FiscalCaptureAccess::class, new class extends FiscalCaptureAccess
        {
            public function allows(User $user): bool
            {
                return true;
            }
        });
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user;
    }

    private function completeData(): array
    {
        return [
            'employers' => [
                ['annual_gross_income' => '350000.25', 'isr_withheld' => '45000.00', 'annual_bonus' => '20000.00', 'vacation_premium' => '5000.00'],
                ['annual_gross_income' => '120000', 'isr_withheld' => '0', 'annual_bonus' => '0', 'vacation_premium' => '0'],
            ],
            'deductions' => array_fill_keys(array_keys(Form::CATEGORIES), '100.25'),
        ];
    }

    private function createCapture(array $data = []): FiscalCapture
    {
        $this->post(route('fiscal-captures.store'), [...$data, 'intent' => 'draft'])->assertRedirect();

        return auth()->user()->fiscalCaptures()->latest('id')->firstOrFail()->load(['employers', 'deductions']);
    }

    private function updateCapture(FiscalCapture $capture, array $data, string $intent = 'draft')
    {
        $capture = app(FiscalCaptureService::class)->open(auth()->user(), $capture->id);

        return $this->post(route('fiscal-captures.simple.update', $capture->id), [
            ...$data, 'intent' => $intent, 'revision' => app(FiscalCaptureService::class)->revision($capture),
        ]);
    }

    private function finalize(FiscalCapture $capture)
    {
        $capture = app(FiscalCaptureService::class)->open(auth()->user(), $capture->id);
        $page = $this->get(route('fiscal-captures.simple.review', $capture->id))->assertOk();
        preg_match('/name="review_token" value="([^"]+)"/', $page->getContent(), $match);

        return $this->updateCapture($capture, ['review_token' => $match[1]], 'finalize');
    }

    public function test_new_form_has_only_four_fields_per_employer_and_eight_deductions_with_no_defaults(): void
    {
        $this->client();
        $response = $this->get(route('fiscal-captures.create'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $html = $response->getContent();
        $this->assertSame(4, substr_count(preg_replace('/<template[\s\S]*?<\/template>/', '', $html), 'data-employer-field='));
        foreach (Form::CATEGORIES as $code => $label) {
            $response->assertSee($label)->assertSee('name="deductions['.$code.']"', false);
        }
        foreach (['institution_type', 'employer_count', 'worked_full_year', 'simultaneous_employers', 'changed_employment', 'subsidy_state', 'beneficiary_reference', 'education_level', 'monthly_gross_salary'] as $field) {
            $response->assertDontSee('name="'.$field, false);
        }
        $response->assertDontSee('Paso 1 de 6')->assertDontSee('value="0.00"', false)->assertSee('Agregar otro patrón')->assertSee('2025');
        $this->assertStringNotContainsString('localStorage', file_get_contents(resource_path('js/fiscal-simple.js')));
    }

    public function test_empty_draft_saves_zero_amounts_and_cannot_finalize_without_income(): void
    {
        $this->client();
        $capture = $this->createCapture();
        $this->assertSame(2, $capture->form_version);
        $this->assertSame('draft', $capture->status);
        $this->assertSame('0.00', $capture->employers->first()->annual_gross_income);
        $this->assertTrue($capture->deductions->every(fn ($row) => $row->amount === '0.00'));
        $this->get(route('fiscal-captures.simple.edit', $capture->id))->assertOk()->assertSessionMissing('_old_input');
        $this->get(route('fiscal-captures.index'))->assertOk()->assertSee(route('fiscal-captures.simple.edit', $capture->id), false);
        $this->get(route('fiscal-captures.simple.review', $capture->id))->assertOk()->assertSee('$0.00 MXN');
        $this->finalize($capture)->assertStatus(422)->assertSee('ingresos anuales positivos');
        $this->assertSame('draft', $capture->fresh()->status);
    }

    public function test_complete_capture_review_and_finalization_do_not_add_benefits_to_gross_income(): void
    {
        $this->client();
        $capture = $this->createCapture($this->completeData());
        $before = $capture->employers->map->getAttributes()->all();
        $this->get(route('fiscal-captures.simple.review', $capture->id))->assertOk()->assertSee('Revisa tu captura')->assertSee('350,000.25')->assertSee('Los campos dejados vacíos');
        $this->finalize($capture)->assertRedirect(route('fiscal-captures.simple.review', $capture->id));
        $capture->refresh()->load(['employers', 'deductions']);
        $this->assertSame('ready', $capture->status);
        $this->assertSame($before, $capture->employers->map->getAttributes()->all());
        $this->assertSame('350000.25', $capture->employers[0]->annual_gross_income);
        $this->assertNull($capture->employers[0]->taxable_income);
        $this->assertNull($capture->employers[0]->exempt_income);
        $this->assertSame('0.00', $capture->employers[1]->annual_bonus);
        $this->assertCount(8, $capture->deductions);
        Notification::assertNothingSent();
    }

    public function test_review_is_required_and_cannot_be_changed_by_finalization_payload(): void
    {
        $this->client();
        $capture = $this->createCapture($this->completeData());
        $this->updateCapture($capture, [], 'finalize')->assertStatus(422)->assertSee('revisión breve');
        $this->updateCapture($capture, [
            'review_token' => app(SimplifiedFiscalCaptureService::class)->reviewToken($capture),
            'employers' => [['annual_gross_income' => '1']],
        ], 'finalize')->assertStatus(422);
        $this->assertSame('350000.25', $capture->employers()->first()->annual_gross_income);
    }

    public function test_benefit_components_must_fit_the_gross_income_even_in_a_draft(): void
    {
        $this->client();
        $data = $this->completeData();
        $data['employers'][0]['annual_gross_income'] = '24999.99';
        $this->post(route('fiscal-captures.store'), [...$data, 'intent' => 'draft'])->assertStatus(422)->assertSee('ya están incluidos');
        $this->assertDatabaseCount('fiscal_captures', 0);
    }

    public static function invalidMoney(): array
    {
        return [['-1'], ['1.001'], ['3,40'], ['3.400,50'], ['1e3'], ['NaN'], ['1000000000000.00'], [['100']], ['<script>bad</script>']];
    }

    #[DataProvider('invalidMoney')]
    public function test_invalid_amounts_are_rejected_for_income_and_deductions_without_partial_writes(mixed $value): void
    {
        $this->client();
        foreach (['income', 'deduction'] as $part) {
            $data = $this->completeData();
            if ($part === 'income') {
                $data['employers'][0]['annual_bonus'] = $value;
            } else {
                $data['deductions']['funeral'] = $value;
            }
            $this->post(route('fiscal-captures.store'), [...$data, 'intent' => 'draft'])->assertStatus(422)->assertSessionMissing('_old_input');
        }
        $this->assertDatabaseCount('fiscal_captures', 0);
    }

    public function test_blank_amounts_become_zero_while_benefits_must_fit_gross_income(): void
    {
        $this->client();
        $capture = $this->createCapture($this->completeData());
        $data = $this->completeData();
        $data['employers'][0]['annual_gross_income'] = null;
        $this->updateCapture($capture, $data)->assertStatus(422)->assertSee('ya están incluidos');
        foreach (['isr_withheld', 'annual_bonus', 'vacation_premium'] as $field) {
            $data = $this->completeData();
            $data['employers'][0][$field] = null;
            $this->updateCapture($capture, $data)->assertRedirect();
            $this->finalize($capture)->assertRedirect();
            $this->assertSame('0.00', $capture->employers()->orderBy('position')->first()->$field);
        }
        foreach (array_keys(Form::CATEGORIES) as $category) {
            $data = $this->completeData();
            $data['deductions'][$category] = null;
            $this->updateCapture($capture, $data)->assertRedirect();
            $this->finalize($capture)->assertRedirect();
            $this->assertSame('0.00', $capture->deductions()->where('category', $category)->sole()->amount);
        }
        $this->assertSame('ready', $capture->fresh()->status);
    }

    public function test_explicit_zero_is_preserved_and_complete_zero_deductions_can_finalize(): void
    {
        $this->client();
        $data = [
            'employers' => [array_fill_keys(array_keys(Form::EMPLOYER_FIELDS), '0')],
            'deductions' => array_fill_keys(array_keys(Form::CATEGORIES), '0'),
        ];
        $capture = $this->createCapture($data);
        $this->finalize($capture)->assertStatus(422)->assertSee('ingresos anuales positivos');
        $this->assertSame('0.00', $capture->employers()->first()->annual_gross_income);
        $this->assertTrue($capture->deductions()->get()->every(fn ($row) => $row->amount === '0.00'));
    }

    public function test_adding_and_removing_employers_and_correcting_ready_capture_persist(): void
    {
        $this->client();
        $data = $this->completeData();
        $capture = $this->createCapture($data);
        $this->finalize($capture)->assertRedirect();
        array_pop($data['employers']);
        $this->updateCapture($capture, $data)->assertRedirect();
        $this->assertSame(1, $capture->employers()->count());
        $this->assertSame('draft', $capture->fresh()->status);
        $this->assertSame('350000.25', $capture->employers()->first()->annual_gross_income);
        $this->finalize($capture)->assertRedirect();
    }

    public function test_employer_limit_and_contiguous_arrays_are_enforced(): void
    {
        $this->client();
        $data = $this->completeData();
        $data['employers'] = array_fill(0, 10, $data['employers'][0]);
        $capture = $this->createCapture($data);
        $this->assertSame(10, $capture->employers()->count());
        $data['employers'][] = $data['employers'][0];
        $this->updateCapture($capture, $data)->assertStatus(422);
        $data['employers'] = [2 => $data['employers'][0]];
        $this->updateCapture($capture, $data)->assertStatus(422);
        $data['employers'] = [];
        $this->updateCapture($capture, $data)->assertStatus(422);
        $this->assertSame(10, $capture->employers()->count());
    }

    public function test_cross_client_access_and_forged_identifiers_are_rejected(): void
    {
        $owner = $this->client();
        $capture = $this->createCapture($this->completeData());
        $this->actingAs(User::factory()->create());
        $this->get(route('fiscal-captures.simple.edit', $capture->id))->assertNotFound();
        $this->get(route('fiscal-captures.simple.review', $capture->id))->assertNotFound();
        $this->post(route('fiscal-captures.simple.update', $capture->id), ['intent' => 'draft'])->assertNotFound();
        $this->actingAs($owner);
        foreach (['user_id', 'status', 'form_version', 'fiscal_year', 'scope_confirmed', 'subsidy_state', 'rfc', 'documents'] as $field) {
            $this->updateCapture($capture, [...$this->completeData(), $field => 'forged'])->assertStatus(422);
        }
        $data = $this->completeData();
        $data['employers'][0]['id'] = 999;
        $this->updateCapture($capture, $data)->assertStatus(422);
    }

    public function test_default_access_roles_and_verification_still_apply_to_new_routes(): void
    {
        $this->get(route('fiscal-captures.create'))->assertRedirect('/login');
        $this->client();
        $capture = $this->createCapture();
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', Role::ADMINISTRADOR)->sole()->id]));
        $this->get(route('fiscal-captures.simple.edit', $capture->id))->assertForbidden();
        $this->actingAs(User::factory()->create(['email_verified_at' => null]));
        $this->get(route('fiscal-captures.simple.edit', $capture->id))->assertRedirect('/email/verify');
        $this->app->instance(FiscalCaptureAccess::class, new FiscalCaptureAccess);
        $this->actingAs($capture->user);
        $this->get(route('fiscal-captures.simple.edit', $capture->id).'?paid=1&authorized=1')->assertForbidden();
    }

    public function test_stale_revision_and_changed_exercise_preserve_saved_information(): void
    {
        $this->client();
        $capture = $this->createCapture($this->completeData());
        $revision = app(FiscalCaptureService::class)->revision($capture);
        $this->updateCapture($capture, [])->assertRedirect();
        $before = $capture->fresh(['employers', 'deductions'])->toArray();
        $this->post(route('fiscal-captures.simple.update', $capture->id), [...$this->completeData(), 'intent' => 'draft', 'revision' => $revision])->assertStatus(409);
        $this->assertSame($before, $capture->fresh(['employers', 'deductions'])->toArray());
        config(['fiscal.fiscal_year' => 2026]);
        $this->updateCapture($capture, $this->completeData())->assertStatus(422);
        $this->assertSame(2025, $capture->fresh()->fiscal_year);
    }

    public function test_query_failure_rolls_back_replaced_rows_and_does_not_expose_sql(): void
    {
        $this->client();
        $capture = $this->createCapture($this->completeData());
        $before = $capture->fresh(['employers', 'deductions'])->toArray();
        $called = 0;
        DB::connection()->beforeExecuting(function ($sql) use (&$called): void {
            if (str_starts_with($sql, 'insert into "fiscal_deductions"') && ++$called === 2) {
                throw new QueryException('wbalance_testing', 'private SQL', ['private amount'], new \Exception('private failure'));
            }
        });
        $this->updateCapture($capture, $this->completeData())->assertStatus(503)->assertDontSee('private SQL')->assertDontSee('private amount');
        $this->assertSame($before, $capture->fresh(['employers', 'deductions'])->toArray());
    }

    public function test_legacy_captures_are_not_reinterpreted_or_modified_by_new_workflow(): void
    {
        $user = $this->client();
        $capture = $user->fiscalCaptures()->create(['institution_type' => 'both', 'changed_employment' => true]);
        $capture->employers()->create(['position' => 1, 'taxable_income' => '300000.25', 'exempt_income' => '20000', 'subsidy_state' => 'unknown']);
        $capture->deductions()->create(['category' => 'tuition', 'amount' => '12000', 'education_level' => 'Secundaria', 'beneficiary_reference' => 'Alumno anterior']);
        $before = $capture->fresh(['employers', 'deductions'])->toArray();
        $this->get(route('fiscal-captures.edit', [$capture->id, 3]))->assertOk()->assertSee('Captura anterior')->assertSee('300000.25');
        $this->get(route('fiscal-captures.simple.edit', $capture->id))->assertNotFound();
        $this->post(route('fiscal-captures.simple.update', $capture->id), ['intent' => 'draft'])->assertNotFound();
        $this->assertSame($before, $capture->fresh(['employers', 'deductions'])->toArray());
        $new = $this->createCapture($this->completeData());
        $this->post(route('fiscal-captures.update', [$new->id, 1]), ['intent' => 'draft'])->assertNotFound();
    }

    public function test_additional_migration_preserves_original_accounts_and_fiscal_values(): void
    {
        $user = $this->client();
        $migration = require database_path('migrations/2026_11_03_000001_add_simplified_fiscal_capture_fields.php');
        $migration->down();
        $capture = $user->fiscalCaptures()->create(['worked_full_year' => false, 'changed_employment' => true]);
        $employer = $capture->employers()->create(['position' => 1, 'taxable_income' => '98765.43', 'exempt_income' => '0', 'subsidy_state' => 'unknown']);
        $deduction = $capture->deductions()->create(['category' => 'tuition', 'amount' => '100', 'education_level' => 'Primaria', 'beneficiary_reference' => 'Alumno']);
        $before = [$user->getAttributes(), $capture->fresh()->getAttributes(), $employer->fresh()->getAttributes(), $deduction->fresh()->getAttributes()];
        $migration->up();
        foreach ([$user, $capture, $employer, $deduction] as $index => $model) {
            $actual = array_intersect_key($model->fresh()->getAttributes(), $before[$index]);
            ksort($actual);
            ksort($before[$index]);
            $this->assertSame($before[$index], $actual);
        }
        $this->assertSame(1, $capture->fresh()->form_version);
        $this->assertNull($employer->fresh()->annual_gross_income);
        $this->assertNull($employer->fresh()->annual_bonus);
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_rollback_refuses_to_discard_new_captures(): void
    {
        $this->client();
        $capture = $this->createCapture($this->completeData());
        $migration = require database_path('migrations/2026_11_03_000001_add_simplified_fiscal_capture_fields.php');
        try {
            $migration->down();
            $this->fail('Rollback must preserve new data.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('conservar', $exception->getMessage());
        }
        $this->assertSame('350000.25', $capture->employers()->first()->annual_gross_income);
    }
}
