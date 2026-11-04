<?php

namespace Tests\Feature;

use App\Models\FiscalCapture;
use App\Models\FiscalDeduction;
use App\Models\Role;
use App\Models\User;
use App\Services\FiscalCaptureAccess;
use App\Services\FiscalCaptureService;
use App\Support\FiscalCaptureForm;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RegistersFiscalCaptureRoutes;
use Tests\Concerns\UsesIsolatedDatabase;
use Tests\TestCase;

class FiscalCaptureFormTest extends TestCase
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

    private function user(string $role = Role::CLIENTE): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->sole()->id]);
    }

    private function allowIsolatedAccess(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->app->instance(FiscalCaptureAccess::class, new class extends FiscalCaptureAccess
        {
            public function allows(User $user): bool
            {
                return true;
            }
        });
    }

    private function capture(User $user, int $count = 2): FiscalCapture
    {
        return app(FiscalCaptureService::class)->save($user, null, 1, 'continue', [
            'institution_type' => 'both', 'employer_count' => (string) $count, 'scope_confirmed' => '1',
        ]);
    }

    private function saveStep(User $user, FiscalCapture $capture, int $step, array $data, string $intent = 'continue')
    {
        $service = app(FiscalCaptureService::class);
        $current = $service->open($user, $capture->id);

        return $this->actingAs($user)->post(route('fiscal-captures.update', [$capture->id, $step]), [
            ...$data, 'intent' => $intent, 'revision' => $service->revision($current),
        ]);
    }

    private function complete(User $user): FiscalCapture
    {
        $capture = $this->capture($user);
        $this->saveStep($user, $capture, 2, ['worked_full_year' => '0', 'simultaneous_employers' => '1', 'changed_employment' => '1'])->assertRedirect();
        $this->saveStep($user, $capture, 3, ['employers' => [
            ['label' => 'Pagador A', 'taxable_income' => '350000.25', 'exempt_income' => '0.00'],
            ['label' => 'Pagador B', 'taxable_income' => '120000.00', 'exempt_income' => '10000.01'],
        ]])->assertRedirect();
        $this->saveStep($user, $capture, 4, ['employers' => [
            ['isr_state' => 'known', 'isr_withheld' => '0.00', 'subsidy_state' => 'not_applicable'],
            ['isr_state' => 'known', 'isr_withheld' => '24000.00', 'subsidy_state' => 'known', 'employment_subsidy' => '0.00'],
        ]])->assertRedirect();
        $this->saveStep($user, $capture, 5, ['has_deductions' => '1', 'selected_categories' => ['medical', 'tuition'], 'deductions' => [
            ['category' => 'medical', 'amount' => '2000.50'],
            ['category' => 'tuition', 'amount' => '12000.00', 'education_level' => 'Secundaria', 'beneficiary_reference' => 'Beneficiario 1'],
        ]])->assertRedirect();

        return $capture->fresh(['employers', 'deductions']);
    }

    public function test_default_access_rejects_verified_clients_even_with_unlock_parameters(): void
    {
        $user = $this->user();
        $capture = $user->fiscalCaptures()->create([]);
        $this->actingAs($user);
        foreach ([route('fiscal-captures.index'), route('fiscal-captures.create'), route('fiscal-captures.edit', [$capture->id, 1])] as $url) {
            $this->get($url.'?paid=1&authorized=1&preview=1')->assertForbidden();
        }
        $this->post(route('fiscal-captures.store'), ['intent' => 'draft', 'paid' => 1])->assertForbidden();
        $this->post(route('fiscal-captures.update', [$capture->id, 1]), ['intent' => 'draft'])->assertForbidden();
        $this->assertDatabaseCount('fiscal_captures', 1);
        $this->get('/cliente/calculadora')->assertOk()->assertSee('Próximamente')->assertDontSee('data-fiscal-form', false);
    }

    public function test_guests_administrators_and_unverified_clients_are_rejected(): void
    {
        $this->get(route('fiscal-captures.create'))->assertRedirect('/login');
        $this->post(route('fiscal-captures.store'), ['intent' => 'draft'])->assertRedirect('/login');
        $this->allowIsolatedAccess();
        $this->actingAs($this->user(Role::ADMINISTRADOR))->get(route('fiscal-captures.create'))->assertForbidden();
        $this->post(route('fiscal-captures.store'), ['intent' => 'draft'])->assertForbidden();
        $client = $this->user();
        $client->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($client)->get(route('fiscal-captures.create'))->assertRedirect('/email/verify');
    }

    public function test_six_steps_render_with_client_layout_and_complete_capture_can_be_finalized(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->complete($user);
        for ($step = 1; $step <= 6; $step++) {
            $this->actingAs($user)->get(route('fiscal-captures.edit', [$capture->id, $step]))->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')->assertSee('Paso '.$step.' de 6')
                ->assertSee('data-fiscal-form', false)->assertSee('images/wa-balance-logo.svg', false)
                ->assertSee('Guardar borrador')->assertSee($user->name);
        }
        $this->saveStep($user, $capture, 6, [], 'finalize')->assertRedirect(route('fiscal-captures.edit', [$capture->id, 6]));
        $this->assertSame('ready', $capture->fresh()->status);
        $this->assertSame('0.00', $capture->employers()->where('position', 1)->sole()->isr_withheld);
        $this->assertSame(2, $capture->employers()->count());
        $this->assertSame(2, $capture->deductions()->count());
        $this->get(route('fiscal-captures.edit', [$capture->id, 6]))->assertOk()->assertSee('No se ha realizado ningún cálculo.')->assertSee('Beneficiario 1');
        Notification::assertNothingSent();
    }

    public function test_incomplete_draft_can_be_saved_retrieved_and_listed_without_fiscal_session_data(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $this->actingAs($user)->post(route('fiscal-captures.store'), ['intent' => 'draft'])->assertRedirect();
        $capture = $user->fiscalCaptures()->sole();
        $this->assertSame('draft', $capture->status);
        $this->assertNull($capture->institution_type);
        $this->assertNull($capture->employer_count);
        $this->get(route('fiscal-captures.edit', [$capture->id, 1]))->assertOk()->assertSee('2025');
        $this->get(route('fiscal-captures.index'))->assertOk()->assertSee('Borrador')->assertSessionMissing('_old_input');
    }

    public function test_completed_step_indicators_use_saved_information_without_changing_it(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user);
        $this->saveStep($user, $capture, 4, ['employers' => [
            ['isr_state' => 'unknown', 'subsidy_state' => 'unknown'],
            ['isr_state' => 'known', 'isr_withheld' => '0', 'subsidy_state' => 'not_applicable'],
        ]])->assertRedirect();
        $capture = $capture->fresh(['employers', 'deductions']);
        $before = $capture->toArray();
        $this->assertSame([], FiscalCaptureForm::completedSteps(null));
        $this->assertSame([1], FiscalCaptureForm::completedSteps($capture));
        $response = $this->get(route('fiscal-captures.edit', [$capture->id, 6]))->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), 'class="is-complete"'));
        $response->assertSee('Paso 1 completado')->assertDontSee('Paso 4 completado');
        $this->assertSame($before, $capture->fresh(['employers', 'deductions'])->toArray());
        $complete = $this->complete($user);
        $this->assertSame([1, 2, 3, 4, 5], FiscalCaptureForm::completedSteps($complete));
        $this->saveStep($user, $complete, 6, [], 'finalize')->assertRedirect();
        $this->assertSame([1, 2, 3, 4, 5, 6], FiscalCaptureForm::completedSteps($complete->fresh(['employers', 'deductions'])));
    }

    public function test_draft_partial_amounts_survive_reload_and_previous_saves_before_navigating(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user, 1);
        $this->saveStep($user, $capture, 3, ['employers' => [['label' => 'Mi pagador', 'taxable_income' => '125000.15', 'exempt_income' => '']]], 'previous')
            ->assertRedirect(route('fiscal-captures.edit', [$capture->id, 2]));
        $employer = $capture->employers()->sole();
        $this->assertSame('125000.15', $employer->taxable_income);
        $this->assertNull($employer->exempt_income);
        $this->get(route('fiscal-captures.edit', [$capture->id, 3]))->assertOk()->assertSee('125000.15')->assertSee('Mi pagador');
    }

    public static function invalidMoney(): array
    {
        return [['-1.00'], ['1.001'], ['1e3'], ['1,000.00'], ['1000000000000.00'], ['NaN'], [['100']], ['<script>bad</script>']];
    }

    #[DataProvider('invalidMoney')]
    public function test_server_rejects_invalid_monetary_inputs_without_changing_data_or_flashing_it(mixed $value): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user, 1);
        $response = $this->saveStep($user, $capture, 3, ['employers' => [['taxable_income' => $value, 'exempt_income' => '0']]], 'draft');
        $response->assertStatus(422)->assertSee('Revisa estos datos')->assertSessionMissing('_old_input');
        $this->assertNull($capture->employers()->sole()->taxable_income);
    }

    public static function missingSteps(): array
    {
        return [[1], [2], [3], [4], [5]];
    }

    #[DataProvider('missingSteps')]
    public function test_continue_requires_the_current_steps_indispensable_fields(int $step): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user, 1);
        $this->saveStep($user, $capture, $step, [])->assertStatus(422);
        $this->assertSame('draft', $capture->fresh()->status);
    }

    public function test_incomplete_capture_cannot_skip_directly_to_ready(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user);
        $this->saveStep($user, $capture, 6, [], 'finalize')->assertStatus(422)->assertSee('Revisar paso 2')->assertSee('Revisar paso 3');
        $this->assertSame('draft', $capture->fresh()->status);
    }

    public function test_unknown_zero_and_not_applicable_are_distinct_and_unknown_prevents_ready(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->complete($user);
        $this->saveStep($user, $capture, 4, ['employers' => [
            ['isr_state' => 'unknown', 'subsidy_state' => 'unknown'],
            ['isr_state' => 'known', 'isr_withheld' => '0', 'subsidy_state' => 'not_applicable'],
        ]])->assertRedirect();
        $rows = $capture->employers()->orderBy('position')->get();
        $this->assertNull($rows[0]->isr_withheld);
        $this->assertNull($rows[0]->employment_subsidy);
        $this->assertSame('0.00', $rows[1]->isr_withheld);
        $this->assertSame('not_applicable', $rows[1]->subsidy_state);
        $this->saveStep($user, $capture, 6, [], 'finalize')->assertStatus(422);
    }

    public function test_unknown_state_cannot_hide_an_amount_and_known_requires_it_on_continue(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user, 1);
        foreach ([['isr_state' => 'unknown', 'isr_withheld' => '12.00'], ['isr_state' => 'known', 'subsidy_state' => 'not_applicable']] as $row) {
            $this->saveStep($user, $capture, 4, ['employers' => [$row]])->assertStatus(422);
        }
    }

    public function test_scope_false_can_be_saved_but_requires_professional_attention_to_continue(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $data = ['institution_type' => 'public', 'employer_count' => '1', 'scope_confirmed' => '0'];
        $this->actingAs($user)->post(route('fiscal-captures.store'), [...$data, 'intent' => 'continue'])->assertStatus(422)->assertSee('atención profesional');
        $this->assertDatabaseCount('fiscal_captures', 0);
        $this->post(route('fiscal-captures.store'), [...$data, 'intent' => 'draft'])->assertRedirect();
        $this->assertFalse($user->fiscalCaptures()->sole()->scope_confirmed);
    }

    public function test_simultaneous_patterns_need_two_but_job_change_can_have_one(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user, 1);
        $this->saveStep($user, $capture, 2, ['worked_full_year' => '1', 'simultaneous_employers' => '1', 'changed_employment' => '1'])->assertStatus(422);
        $this->saveStep($user, $capture, 2, ['worked_full_year' => '1', 'simultaneous_employers' => '0', 'changed_employment' => '1'])->assertRedirect();
    }

    public function test_limits_of_ten_employers_and_fifty_deductions_are_enforced_on_the_server(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $this->actingAs($user)->post(route('fiscal-captures.store'), ['intent' => 'draft', 'employer_count' => 11])->assertStatus(422);
        $capture = $this->capture($user, 10);
        $this->assertSame(10, $capture->employers()->count());
        $data = ['has_deductions' => '1', 'selected_categories' => ['medical'], 'deductions' => array_fill(0, 50, ['category' => 'medical', 'amount' => '0.01'])];
        $this->saveStep($user, $capture, 5, $data)->assertRedirect();
        $this->assertSame(50, $capture->deductions()->count());
        $data['deductions'][] = ['category' => 'medical', 'amount' => '0.01'];
        $this->saveStep($user, $capture, 5, $data)->assertStatus(422);
        $this->assertSame(50, $capture->deductions()->count());
    }

    public function test_selected_categories_and_tuition_details_are_required_conditionally(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user);
        foreach ([
            ['has_deductions' => '1'],
            ['has_deductions' => '1', 'selected_categories' => ['tuition'], 'deductions' => [['category' => 'tuition', 'amount' => '1']]],
            ['has_deductions' => '0', 'selected_categories' => ['medical'], 'deductions' => [['category' => 'medical', 'amount' => '1']]],
            ['has_deductions' => '1', 'selected_categories' => ['other'], 'deductions' => [['category' => 'other', 'amount' => '1']]],
        ] as $data) {
            $this->saveStep($user, $capture, 5, $data)->assertStatus(422);
        }
        $this->saveStep($user, $capture, 5, ['has_deductions' => '1', 'selected_categories' => ['tuition'], 'deductions' => [['category' => 'tuition', 'amount' => '1']]], 'draft')->assertRedirect();
        $this->assertNull($capture->deductions()->sole()->education_level);
    }

    public function test_all_six_categories_and_repeated_tuition_beneficiary_can_be_saved(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user);
        $rows = array_map(fn ($category) => ['category' => $category, 'amount' => '10.00', ...($category === 'tuition' ? ['education_level' => 'Primaria', 'beneficiary_reference' => 'Beneficiario 1'] : [])], FiscalDeduction::CATEGORIES);
        $rows[] = ['category' => 'tuition', 'amount' => '20.00', 'education_level' => 'Secundaria', 'beneficiary_reference' => 'Beneficiario 1'];
        $this->saveStep($user, $capture, 5, ['has_deductions' => '1', 'selected_categories' => FiscalDeduction::CATEGORIES, 'deductions' => $rows])->assertRedirect();
        $this->assertSame(7, $capture->deductions()->count());
    }

    public function test_cross_client_access_and_forged_nested_identifiers_are_rejected(): void
    {
        $this->allowIsolatedAccess();
        $owner = $this->user();
        $other = $this->user();
        $capture = $this->capture($owner, 1);
        $this->actingAs($other)->get(route('fiscal-captures.edit', [$capture->id, 1]))->assertNotFound();
        $this->post(route('fiscal-captures.update', [$capture->id, 1]), ['intent' => 'draft'])->assertNotFound();
        $this->saveStep($owner, $capture, 3, ['employers' => [['id' => 999, 'fiscal_capture_id' => 999, 'taxable_income' => '100']]], 'draft')->assertStatus(422);
        foreach (['user_id', 'fiscal_year', 'status', 'rfc', 'efirma'] as $field) {
            $this->saveStep($owner, $capture, 1, [$field => 'forged'], 'draft')->assertStatus(422);
        }
        $this->assertSame($owner->id, $capture->fresh()->user_id);
    }

    public function test_ready_capture_remains_correctable_and_partial_changes_return_it_to_draft(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->complete($user);
        $this->saveStep($user, $capture, 6, [], 'finalize')->assertRedirect();
        $this->saveStep($user, $capture, 2, ['worked_full_year' => null], 'draft')->assertRedirect();
        $this->assertSame('draft', $capture->fresh()->status);
        $this->assertNull($capture->fresh()->worked_full_year);
        $this->saveStep($user, $capture, 6, [], 'finalize')->assertStatus(422);
    }

    public function test_reducing_employers_requires_confirmation_and_preserves_remaining_amounts(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->complete($user);
        $this->saveStep($user, $capture, 2, ['simultaneous_employers' => '0'], 'draft')->assertRedirect();
        $data = ['institution_type' => 'public', 'employer_count' => '1', 'scope_confirmed' => '1'];
        $this->saveStep($user, $capture, 1, $data)->assertStatus(422);
        $this->assertSame(2, $capture->employers()->count());
        $this->saveStep($user, $capture, 1, [...$data, 'confirm_reduction' => '1'])->assertRedirect();
        $this->assertSame(1, $capture->employers()->count());
        $this->assertSame('350000.25', $capture->employers()->sole()->taxable_income);
    }

    public function test_stale_revision_does_not_overwrite_another_tabs_data(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user);
        $service = app(FiscalCaptureService::class);
        $revision = $service->revision($service->open($user, $capture->id));
        $this->saveStep($user, $capture, 2, ['worked_full_year' => '1'], 'draft')->assertRedirect();
        $this->post(route('fiscal-captures.update', [$capture->id, 2]), ['intent' => 'draft', 'revision' => $revision, 'worked_full_year' => '0'])->assertStatus(409);
        $this->assertTrue($capture->fresh()->worked_full_year);
    }

    public function test_transaction_rolls_back_deleted_deductions_when_any_insert_fails_without_logging_sql(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->complete($user);
        $before = $capture->deductions()->get()->toArray();
        $called = 0;
        DB::connection()->beforeExecuting(function ($sql) use (&$called): void {
            if (str_starts_with($sql, 'insert into "fiscal_deductions"') && ++$called === 2) {
                throw new QueryException('wbalance_testing', 'private SQL', ['private amount'], new \Exception('private failure'));
            }
        });
        $this->saveStep($user, $capture, 5, ['has_deductions' => '1', 'selected_categories' => ['medical'], 'deductions' => [['category' => 'medical', 'amount' => '1'], ['category' => 'medical', 'amount' => '2']]])->assertStatus(503)->assertDontSee('private SQL')->assertDontSee('private amount');
        $this->assertSame($before, $capture->deductions()->get()->toArray());
    }

    public function test_prior_exercise_drafts_are_not_reused_and_html_values_are_escaped(): void
    {
        $this->allowIsolatedAccess();
        $user = $this->user();
        $capture = $this->capture($user, 1);
        $unsafe = '<script>alert(1)</script>';
        $this->saveStep($user, $capture, 3, ['employers' => [['label' => $unsafe]]], 'draft')->assertRedirect();
        $this->get(route('fiscal-captures.edit', [$capture->id, 3]))->assertOk()->assertSee($unsafe)->assertDontSee($unsafe, false);
        config(['fiscal.fiscal_year' => 2026]);
        $this->saveStep($user, $capture, 1, [], 'draft')->assertStatus(422)->assertSee('otro ejercicio');
        $this->assertSame(2025, $capture->fresh()->fiscal_year);
    }
}
