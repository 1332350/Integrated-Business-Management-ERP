<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\CompanyBranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyBranchManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_administrator_can_create_and_update_company_profile(): void
    {
        $administrator = $this->administrator();

        $this->actingAs($administrator)
            ->post(route('company.save'), $this->companyData())
            ->assertRedirect(route('company.edit'));

        $company = Company::query()->firstOrFail();
        $this->assertSame('ACME-01', $company->company_code);
        $this->assertSame('Acme Group', $company->name);
        $this->assertSame('8.50', $company->tax_rate);

        $this->actingAs($administrator)
            ->post(route('company.save'), $this->companyData([
                'name' => 'Acme Holdings',
                'tax_enabled' => '0',
                'tax_rate' => '0',
            ]))
            ->assertRedirect(route('company.edit'));

        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'name' => 'Acme Holdings',
            'tax_enabled' => false,
        ]);
    }

    public function test_administrator_can_create_branch_and_duplicate_codes_are_rejected_case_insensitively(): void
    {
        $administrator = $this->administrator();
        Company::query()->create([
            'company_code' => 'ACME',
            'name' => 'Acme Group',
        ]);

        $this->actingAs($administrator)
            ->post(route('branches.store'), $this->branchData(['branch_code' => 'shop03']))
            ->assertRedirect();

        $this->assertDatabaseHas('branches', [
            'branch_code' => 'SHOP03',
            'created_by' => $administrator->id,
            'updated_by' => $administrator->id,
        ]);

        $this->actingAs($administrator)
            ->post(route('branches.store'), $this->branchData(['branch_code' => 'SHOP03']))
            ->assertSessionHasErrors('branch_code');
    }

    public function test_administrator_can_create_warehouse_and_branch_relationship_is_available(): void
    {
        $administrator = $this->administrator();
        $branch = $this->createBranch();

        $this->actingAs($administrator)
            ->post(route('warehouses.store'), [
                'warehouse_code' => 'wh02',
                'warehouse_name' => 'Overflow Warehouse',
                'branch_id' => $branch->id,
                'warehouse_manager' => 'Taylor Manager',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $warehouse = Warehouse::query()->where('warehouse_code', 'WH02')->firstOrFail();
        $this->assertSame($branch->id, $warehouse->branch->id);
        $this->assertTrue($branch->warehouses()->whereKey($warehouse->id)->exists());
    }

    public function test_guests_and_non_administrators_cannot_manage_company_settings(): void
    {
        $this->get(route('erp.dashboard'))->assertRedirect(route('login'));

        $branch = $this->createBranch();
        $nonAdministrator = User::factory()->create();

        $this->actingAs($nonAdministrator)
            ->get(route('branches.index'))
            ->assertForbidden();

        $this->actingAs($nonAdministrator)
            ->post(route('context.branch'), ['branch_id' => null])
            ->assertForbidden();

        $this->actingAs($nonAdministrator)
            ->put(route('branches.update', $branch), $this->branchData([
                'branch_code' => $branch->branch_code,
                'branch_name' => 'Unauthorized edit',
            ]))
            ->assertForbidden();

        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'branch_name' => $branch->branch_name,
        ]);
    }

    public function test_homepage_redirects_guests_to_login_and_administrators_to_dashboard(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        $administrator = $this->administrator();

        $this->actingAs($administrator)
            ->get('/')
            ->assertRedirect(route('erp.dashboard'));
    }

    public function test_administrator_can_deactivate_branch_and_audit_updated_by_is_recorded(): void
    {
        $administrator = $this->administrator();
        $branch = $this->createBranch();

        $this->actingAs($administrator)
            ->put(route('branches.update', $branch), $this->branchData([
                'branch_code' => $branch->branch_code,
                'branch_name' => $branch->branch_name,
                'is_active' => '0',
            ]))
            ->assertRedirect(route('branches.show', $branch));

        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'is_active' => false,
            'updated_by' => $administrator->id,
        ]);
    }

    public function test_branch_with_warehouse_cannot_be_deleted(): void
    {
        $administrator = $this->administrator();
        $branch = $this->createBranch();
        $branch->warehouses()->create([
            'warehouse_code' => 'WH03',
            'warehouse_name' => 'Branch Warehouse',
            'is_active' => true,
        ]);

        $this->actingAs($administrator)
            ->delete(route('branches.destroy', $branch))
            ->assertRedirect(route('branches.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
    }

    public function test_branch_and_warehouse_status_changes_are_audited(): void
    {
        $administrator = $this->administrator();
        $branch = $this->createBranch();
        $warehouse = $branch->warehouses()->create([
            'warehouse_code' => 'WHSTATUS',
            'warehouse_name' => 'Status Warehouse',
            'warehouse_type' => 'main',
            'is_active' => true,
        ]);

        $this->actingAs($administrator)
            ->post(route('branches.status', $branch), ['is_active' => false])
            ->assertRedirect();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'company.branch.status_changed',
            'target_id' => $branch->id,
        ]);

        $this->post(route('warehouses.status', $warehouse), ['is_active' => false])
            ->assertRedirect();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'branch.warehouse.status_changed',
            'target_id' => $warehouse->id,
        ]);
        $this->assertSame('main', $warehouse->fresh()->warehouse_type);
    }

    public function test_initial_locations_seed_idempotently_and_warehouse_belongs_to_head_office(): void
    {
        Company::query()->create([
            'company_code' => 'ACME',
            'name' => 'Acme Group',
        ]);

        $this->seed(CompanyBranchSeeder::class);
        $this->seed(CompanyBranchSeeder::class);

        $this->assertDatabaseCount('branches', 3);
        $this->assertDatabaseCount('warehouses', 1);
        $this->assertDatabaseHas('warehouses', [
            'warehouse_code' => 'WH01',
            'branch_id' => Branch::query()->where('branch_code', 'HO')->value('id'),
        ]);
        $this->assertDatabaseHas('branches', [
            'branch_code' => 'HO',
            'company_id' => Company::query()->where('company_code', 'ACME')->value('id'),
        ]);
    }

    public function test_login_rejects_non_administrator_accounts(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_rejects_an_administrator_with_an_invalid_password(): void
    {
        $administrator = $this->administrator();

        $this->post(route('login.store'), [
            'email' => $administrator->email,
            'password' => 'incorrect-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_administrator_can_sign_in_and_management_pages_render(): void
    {
        $administrator = $this->administrator();
        $branch = $this->createBranch();
        Company::query()->firstOrFail()->update([
            'email' => 'office@example.test',
            'currency_code' => 'USD',
        ]);
        $this->seed(CompanyBranchSeeder::class);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Integrated Business Management ERP')
            ->assertSee('Sign in to your account')
            ->assertSee('Remember me')
            ->assertSee('data-password-toggle="password"', false);

        $this->post(route('login.store'), [
            'email' => strtoupper($administrator->email),
            'password' => 'password',
        ])->assertRedirect(route('erp.dashboard'));

        $this->assertAuthenticatedAs($administrator);

        $this->get(route('erp.dashboard'))
            ->assertOk()
            ->assertSee('Company & Branch Management')
            ->assertSee('Test Company')
            ->assertSee('office@example.test')
            ->assertSee('Tax configuration')
            ->assertSee('erp-sidebar', false)
            ->assertSee('Open navigation')
            ->assertSee('active_branch_id_mobile', false);
        $this->get(route('company.edit'))
            ->assertOk()
            ->assertSee('Company profile')
            ->assertSee('data-loading-form', false);
        $this->get(route('branches.index', ['search' => 'shop']))
            ->assertOk()
            ->assertSee($branch->branch_name)
            ->assertSee('data-loading-button', false);
        $this->get(route('branches.create'))->assertOk()->assertSee('Add branch');
        $this->get(route('branches.show', $branch))->assertOk()->assertSee($branch->branch_name);
        $this->get(route('branches.edit', $branch))->assertOk()->assertSee('Edit '.$branch->branch_name);
        $this->get(route('warehouses.index'))->assertOk()->assertSee('Central Warehouse');
        $this->get(route('warehouses.create'))->assertOk()->assertSee('Add warehouse');
        $warehouse = Warehouse::query()->firstOrFail();
        $this->get(route('warehouses.show', $warehouse))->assertOk()->assertSee($warehouse->warehouse_name);
        $this->get(route('warehouses.edit', $warehouse))->assertOk()->assertSee('Edit '.$warehouse->warehouse_name);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_branch_context_filters_warehouses_and_prefills_warehouse_creation(): void
    {
        $administrator = $this->administrator();
        $selectedBranch = $this->createBranch();
        $otherBranch = $this->createBranch(['branch_code' => 'SHOP04', 'branch_name' => 'Shop 04']);
        $selectedWarehouse = $selectedBranch->warehouses()->create([
            'warehouse_code' => 'WH-SELECTED',
            'warehouse_name' => 'Selected Branch Store',
            'is_active' => true,
        ]);
        $otherBranch->warehouses()->create([
            'warehouse_code' => 'WH-OTHER',
            'warehouse_name' => 'Other Branch Store',
            'is_active' => false,
        ]);

        $this->actingAs($administrator)
            ->post(route('context.branch'), ['branch_id' => $selectedBranch->id])
            ->assertRedirect();

        $this->assertSame($selectedBranch->id, session('active_branch_id'));
        $this->get(route('warehouses.index'))
            ->assertOk()
            ->assertSee($selectedWarehouse->warehouse_name)
            ->assertDontSee('Other Branch Store');
        $this->get(route('warehouses.index', ['branch_id' => '', 'status' => 'inactive']))
            ->assertOk()
            ->assertSee('Other Branch Store')
            ->assertDontSee($selectedWarehouse->warehouse_name);
        $this->get(route('warehouses.create'))
            ->assertOk()
            ->assertSee('value="'.$selectedBranch->id.'" selected', false);

        $this->get(route('warehouses.index', ['branch_id' => '']))
            ->assertOk()
            ->assertSee('Other Branch Store');
    }

    private function administrator(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }

    private function createBranch(array $overrides = []): Branch
    {
        $company = Company::query()->firstOrCreate(
            ['company_code' => 'TEST'],
            ['name' => 'Test Company'],
        );

        return $company->branches()->create($this->branchData($overrides));
    }

    private function companyData(array $overrides = []): array
    {
        return array_merge([
            'company_code' => 'acme-01',
            'name' => 'Acme Group',
            'currency_code' => 'USD',
            'tax_enabled' => '1',
            'tax_name' => 'VAT',
            'tax_rate' => '8.50',
            'is_active' => '1',
        ], $overrides);
    }

    private function branchData(array $overrides = []): array
    {
        return array_merge([
            'branch_code' => 'SHOP03',
            'branch_name' => 'Shop 03',
            'branch_type' => 'retail_shop',
            'branch_manager' => 'Alex Manager',
            'is_active' => '1',
        ], $overrides);
    }
}
