<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Branch;
use App\Models\PlatformRole;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserInvitation;
use App\Models\Warehouse;
use App\Services\TenantProvisioningService;
use Database\Seeders\ErpAccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class PlatformTenantManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_super_admin_can_create_tenant_and_open_management_ui(): void
    {
        $admin = $this->platformSuperAdmin();
        $this->actingAs($admin);

        $this->get(route('platform.tenants.index'))->assertOk()->assertSee('Customer tenants');
        $this->get(route('platform.tenants.create'))->assertOk()->assertSee('Create customer tenant');
        $this->post(route('platform.tenants.store'), [
            'name' => 'New Customer',
            'code' => 'NEW-CUSTOMER',
            'contact_email' => 'contact@customer.example',
            'contact_phone' => '+1 555 0100',
        ])->assertRedirect();

        $tenant = Tenant::query()->where('slug', 'new-customer')->firstOrFail();
        $this->assertSame('active', $tenant->status);
        $this->assertSame('contact@customer.example', $tenant->settings['contact_email']);
        $this->assertSame('+1 555 0100', $tenant->settings['contact_phone']);
        $this->assertSame($admin->id, $tenant->created_by);
        $this->assertSame(0, $tenant->memberships()->count());
        $this->assertSame(0, $tenant->companies()->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tenant.created',
            'module' => 'platform_tenants',
            'actor_user_id' => $admin->id,
            'tenant_id' => null,
        ]);
        $this->get(route('platform.tenants.show', $tenant))->assertOk()->assertSee('Step 2 · Company Profile');
        $this->get(route('platform.tenants.index', ['search' => 'NEW-CUSTOMER']))
            ->assertOk()
            ->assertSee('New Customer');
    }

    public function test_platform_super_admin_can_create_company_linked_only_to_selected_tenant(): void
    {
        $admin = $this->platformSuperAdmin();
        $tenant = Tenant::query()->create(['name' => 'Company Tenant', 'slug' => 'company-tenant']);
        $otherTenant = Tenant::query()->create(['name' => 'Other Tenant', 'slug' => 'other-tenant']);
        Storage::fake('public');

        $this->actingAs($admin)
            ->post(route('platform.tenants.companies.store', $tenant), [
                'company_code' => 'co-one',
                'name' => 'Company One',
                'email' => 'office@company.example',
                'telephone' => '+1 555 0101',
                'currency_code' => 'usd',
                'logo' => UploadedFile::fake()->create('company.png', 20, 'image/png'),
            ])
            ->assertRedirect(route('platform.tenants.show', $tenant));

        $company = Company::query()->where('company_code', 'CO-ONE')->firstOrFail();
        $this->assertSame($tenant->id, $company->tenant_id);
        $this->assertNotSame($otherTenant->id, $company->tenant_id);
        $this->assertSame('USD', $company->currency_code);
        Storage::disk('public')->assertExists($company->logo_path);
        $this->assertSame(0, $tenant->memberships()->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tenant.company_created',
            'target_id' => $company->id,
            'actor_user_id' => $admin->id,
        ]);

        $this->post(route('platform.tenants.companies.store', $tenant), [
            'company_code' => 'CO-TWO',
            'name' => 'Second Company',
        ])->assertRedirect(route('platform.tenants.show', $tenant));
        $this->assertDatabaseHas('companies', [
            'tenant_id' => $tenant->id,
            'company_code' => 'CO-TWO',
        ]);
    }

    public function test_platform_super_admin_can_suspend_and_activate_tenant_with_audit(): void
    {
        $admin = $this->platformSuperAdmin();
        $tenant = Tenant::query()->create(['name' => 'Status Tenant', 'slug' => 'status-tenant']);

        $this->actingAs($admin)
            ->post(route('platform.tenants.status', $tenant), ['status' => 'suspended'])
            ->assertRedirect(route('platform.tenants.show', $tenant));
        $this->assertSame('suspended', $tenant->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tenant.status_changed',
            'old_values->status' => 'active',
            'new_values->status' => 'suspended',
        ]);

        $this->post(route('platform.tenants.status', $tenant), ['status' => 'active'])
            ->assertRedirect();
        $this->assertSame('active', $tenant->fresh()->status);
    }

    public function test_company_onboarding_creates_one_head_office_multiple_branches_and_branch_scoped_warehouses(): void
    {
        $admin = $this->platformSuperAdmin();
        $tenant = Tenant::query()->create(['name' => 'Onboarding Tenant', 'slug' => 'onboarding-tenant']);
        $company = $tenant->companies()->create([
            'company_code' => 'ONBOARD',
            'name' => 'Onboarding Company',
        ]);
        $this->actingAs($admin);

        $this->post(route('platform.tenants.companies.head-office.store', [$tenant, $company]), [
            'branch_code' => 'onboard-ho',
            'branch_name' => 'Onboarding Head Office',
        ])->assertRedirect(route('platform.tenants.show', $tenant));

        $headOffice = $company->branches()->where('branch_type', 'head_office')->firstOrFail();
        $this->assertSame('ONBOARD-HO', $headOffice->branch_code);

        $this->post(route('platform.tenants.companies.branches.store', [$tenant, $company]), [
            'branch_code' => 'onboard-north',
            'branch_name' => 'North Branch',
            'branch_type' => 'retail_shop',
        ])->assertRedirect();
        $this->post(route('platform.tenants.companies.branches.store', [$tenant, $company]), [
            'branch_code' => 'onboard-south',
            'branch_name' => 'South Branch',
            'branch_type' => 'retail_shop',
        ])->assertRedirect();

        $this->assertSame(3, $company->branches()->count());
        $north = $company->branches()->where('branch_code', 'ONBOARD-NORTH')->firstOrFail();
        $this->post(route('platform.tenants.companies.branches.warehouses.store', [$tenant, $company, $headOffice]), [
            'warehouse_code' => 'onboard-main',
            'warehouse_name' => 'Head Office Warehouse',
        ])->assertRedirect();
        $this->post(route('platform.tenants.companies.branches.warehouses.store', [$tenant, $company, $north]), [
            'warehouse_code' => 'onboard-north-wh',
            'warehouse_name' => 'North Warehouse',
        ])->assertRedirect();

        $this->assertSame(1, $headOffice->warehouses()->count());
        $this->assertSame(1, $north->warehouses()->count());
        $this->get(route('platform.tenants.show', $tenant))
            ->assertOk()
            ->assertSee('Tenant → Company')
            ->assertSee('Head Office')
            ->assertSee('North Warehouse');
    }

    public function test_head_office_cannot_be_created_twice_for_a_company(): void
    {
        $admin = $this->platformSuperAdmin();
        $tenant = Tenant::query()->create(['name' => 'Unique Head Office', 'slug' => 'unique-head-office']);
        $company = $tenant->companies()->create([
            'company_code' => 'UNIQUE-HO',
            'name' => 'Unique Head Office Company',
        ]);
        $company->branches()->create([
            'branch_code' => 'UNIQUE-HO-BR',
            'branch_name' => 'Existing Head Office',
            'branch_type' => 'head_office',
        ]);

        $this->actingAs($admin)
            ->post(route('platform.tenants.companies.head-office.store', [$tenant, $company]), [
                'branch_code' => 'UNIQUE-HO-SECOND',
                'branch_name' => 'Duplicate Head Office',
            ])
            ->assertStatus(409);

        $this->assertSame(1, $company->branches()->where('branch_type', 'head_office')->count());
    }

    public function test_cross_tenant_company_and_branch_ids_are_rejected_during_onboarding(): void
    {
        $admin = $this->platformSuperAdmin();
        $tenant = Tenant::query()->create(['name' => 'Primary', 'slug' => 'primary-onboarding']);
        $company = $tenant->companies()->create([
            'company_code' => 'PRIMARY',
            'name' => 'Primary Company',
        ]);
        $otherTenant = Tenant::query()->create(['name' => 'External', 'slug' => 'external-onboarding']);
        $otherCompany = $otherTenant->companies()->create([
            'company_code' => 'EXTERNAL',
            'name' => 'External Company',
        ]);
        $externalBranch = $otherCompany->branches()->create([
            'branch_code' => 'EXTERNAL-BR',
            'branch_name' => 'External Head Office',
            'branch_type' => 'head_office',
        ]);

        $this->actingAs($admin)
            ->post(route('platform.tenants.companies.head-office.store', [$tenant, $otherCompany]), [
                'branch_code' => 'INVALID-HO',
                'branch_name' => 'Invalid Head Office',
            ])
            ->assertNotFound();

        $this->post(route('platform.tenants.companies.branches.warehouses.store', [$tenant, $company, $externalBranch]), [
            'warehouse_code' => 'INVALID-WH',
            'warehouse_name' => 'Invalid Warehouse',
        ])->assertNotFound();

        $this->assertDatabaseMissing('branches', ['branch_code' => 'INVALID-HO']);
        $this->assertDatabaseMissing('warehouses', ['warehouse_code' => 'INVALID-WH']);
    }

    public function test_platform_super_admin_cannot_use_unscoped_legacy_branch_routes(): void
    {
        $admin = $this->platformSuperAdmin();

        $this->actingAs($admin)
            ->get(route('branches.index'))
            ->assertForbidden();
    }

    public function test_platform_onboarding_invites_owner_who_activates_and_logs_in_to_the_tenant_company(): void
    {
        $admin = $this->platformSuperAdmin();
        $this->actingAs($admin)
            ->post(route('platform.tenants.store'), [
                'name' => 'Owner Tenant',
                'code' => 'owner-tenant',
            ])
            ->assertRedirect();
        $tenant = Tenant::query()->where('slug', 'owner-tenant')->firstOrFail();
        $foreignTenant = Tenant::query()->create(['name' => 'Foreign Tenant', 'slug' => 'foreign-tenant']);
        $foreignTenant->companies()->create([
            'company_code' => 'FOREIGN',
            'name' => 'Foreign Company Data',
        ]);
        $this->post(route('platform.tenants.companies.store', $tenant), [
            'company_code' => 'OWNER-CO',
            'name' => 'Owner Company',
        ])->assertRedirect(route('platform.tenants.show', $tenant));
        $company = $tenant->companies()->firstOrFail();
        $this->post(route('platform.tenants.companies.head-office.store', [$tenant, $company]), [
            'branch_code' => 'OWNER-HO',
            'branch_name' => 'Owner Head Office',
        ])->assertRedirect(route('platform.tenants.show', $tenant));
        $headOffice = $company->branches()->where('branch_type', 'head_office')->firstOrFail();
        $this->post(route('platform.tenants.companies.branches.warehouses.store', [$tenant, $company, $headOffice]), [
            'warehouse_code' => 'OWNER-WH',
            'warehouse_name' => 'Owner Warehouse',
        ])->assertRedirect(route('platform.tenants.show', $tenant));
        $warehouse = $headOffice->warehouses()->firstOrFail();
        $this->get(route('platform.tenants.show', $tenant))
            ->assertOk()
            ->assertSee('Step 4 of 5')
            ->assertSee('Review and complete');
        $ownerResponse = $this->post(route('platform.tenants.owner.store', $tenant), [
            'name' => 'Morgan Owner',
            'email' => 'morgan.owner@example.test',
        ])
            ->assertRedirect(route('platform.tenants.show', $tenant));

        $owner = User::query()->where('email', 'morgan.owner@example.test')->firstOrFail();
        $ownerRole = $tenant->roles()->where('code', 'company-owner')->firstOrFail();
        $invitation = UserInvitation::query()->where('tenant_id', $tenant->id)->where('user_id', $owner->id)->firstOrFail();
        $this->assertTrue($ownerRole->is_owner_role);
        $this->assertTrue($ownerRole->is_protected);
        $this->assertSame('Morgan', $owner->profile()->value('first_name'));
        $this->assertSame('Owner', $owner->profile()->value('last_name'));
        $this->assertSame('Morgan Owner', $owner->profile()->value('display_name'));
        $this->assertSame('invited', $owner->tenantMemberships()->where('tenant_id', $tenant->id)->value('status'));
        $this->assertSame($tenant->id, $company->fresh()->tenant_id);
        $this->assertDatabaseHas('user_invitation_roles', [
            'invitation_id' => $invitation->id,
            'tenant_id' => $tenant->id,
            'role_id' => $ownerRole->id,
        ]);
        $this->assertSame(0, $owner->platformRoles()->count());
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'action' => 'tenant.initial_owner.invited',
            'actor_user_id' => $admin->id,
            'target_user_id' => $owner->id,
        ]);
        $plainUrl = $ownerResponse->getSession()->get('owner_invitation_url');
        $this->assertIsString($plainUrl);
        $plainToken = basename(parse_url($plainUrl, PHP_URL_PATH));
        $this->assertSame(64, strlen($plainToken));
        $this->assertSame(hash('sha256', $plainToken), $invitation->token_hash);

        auth()->logout();
        $this->get(route('user-invitations.accept', $plainToken))->assertOk();
        $acceptResponse = $this->post(route('user-invitations.accept.store', $plainToken), [
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
        ]);
        $acceptResponse->assertRedirect(route('tenant.dashboard'))
            ->assertSessionHas('active_tenant_id', $tenant->id)
            ->assertSessionHas('active_branch_id', $headOffice->id)
            ->assertSessionHas('active_warehouse_id', $warehouse->id);

        $this->assertSame('active', $owner->fresh()->tenantMemberships()->where('tenant_id', $tenant->id)->value('status'));
        $this->actingAs($admin)
            ->get(route('platform.tenants.show', $tenant))
            ->assertOk()
            ->assertSee('Onboarding is complete')
            ->assertSee('Step 5 of 5');
        $this->assertDatabaseHas('user_roles', [
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
        ]);
        $this->assertSame($tenant->id, $company->fresh()->tenant_id);
        $this->actingAs($owner->fresh())
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertSee('Owner Company')
            ->assertSee('Owner Head Office');
        $this->get(route('branches.index'))->assertOk()->assertSee('Owner Head Office');
        $this->get(route('warehouses.index'))->assertOk()->assertSee('Owner Warehouse');
        $this->get(route('users.dashboard'))->assertOk()->assertSee('User management');
        $this->get(route('roles.index'))->assertOk()->assertSee('Roles');
        $this->get(route('platform.tenants.index'))->assertForbidden();
        $this->withSession(['active_tenant_id' => $foreignTenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertSee('Owner Company')
            ->assertDontSee('Foreign Company Data');
        $this->post(route('tenant.context.store'), ['tenant_id' => $foreignTenant->id])->assertForbidden();
        $this->get(route('tenant.company.edit'))->assertOk()->assertSee('Owner Company');

        Storage::fake('public');
        $this->post(route('tenant.company.save'), [
            'company_code' => 'OWNER-CO',
            'name' => 'Owner Company Updated',
            'address' => '1 Tenant Way',
            'currency_code' => 'USD',
            'tax_rate' => '0',
            'tax_enabled' => '0',
            'logo' => UploadedFile::fake()->create('owner-company.png', 20, 'image/png'),
        ])->assertRedirect(route('tenant.company.edit'));
        $this->assertSame('Owner Company Updated', $company->fresh()->name);
        Storage::disk('public')->assertExists($company->fresh()->logo_path);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'action' => 'company.profile.updated',
            'actor_user_id' => $owner->id,
        ]);

        $this->delete(route('users.roles.remove', [$owner, $ownerRole]))
            ->assertSessionHasErrors();
        $this->assertDatabaseHas('user_roles', [
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
        ]);

        auth()->logout();
        $loginResponse = $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'StrongPassword123',
        ]);
        $loginResponse->assertRedirect(route('tenant.dashboard'))
            ->assertSessionHas('active_tenant_id', $tenant->id)
            ->assertSessionHas('active_branch_id', $headOffice->id)
            ->assertSessionHas('active_warehouse_id', $warehouse->id);
    }

    public function test_platform_account_cannot_become_initial_company_owner(): void
    {
        $admin = $this->platformSuperAdmin();
        $tenant = Tenant::query()->create(['name' => 'Separated Roles', 'slug' => 'separated-roles']);
        $company = $tenant->companies()->create([
            'company_code' => 'SEPARATED',
            'name' => 'Separated Company',
        ]);
        $company->branches()->create([
            'branch_code' => 'SEPARATED-HO',
            'branch_name' => 'Separated Head Office',
            'branch_type' => 'head_office',
        ]);

        $this->actingAs($admin)
            ->from(route('platform.tenants.show', $tenant))
            ->post(route('platform.tenants.owner.store', $tenant), [
                'name' => $admin->name,
                'email' => $admin->email,
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame(0, $tenant->memberships()->count());
        $this->assertSame(0, $tenant->roles()->count());
        $this->assertSame(1, $admin->platformRoles()->count());
    }

    public function test_company_user_with_multiple_tenants_can_select_only_an_authorized_workspace(): void
    {
        $this->seed(ErpAccessControlSeeder::class);
        $user = User::factory()->create(['is_admin' => false]);
        $tenants = collect();
        $headOffices = collect();

        foreach (['workspace-a', 'workspace-b'] as $suffix) {
            $tenant = Tenant::query()->create(['name' => "Tenant {$suffix}", 'slug' => $suffix]);
            $company = $tenant->companies()->create([
                'company_code' => strtoupper($suffix),
                'name' => "Company {$suffix}",
            ]);
            $headOffice = $company->branches()->create([
                'branch_code' => strtoupper($suffix.'-ho'),
                'branch_name' => "Head Office {$suffix}",
                'branch_type' => 'head_office',
            ]);
            $tenant->memberships()->create([
                'user_id' => $user->id,
                'status' => 'active',
                'joined_at' => now(),
            ]);
            $role = app(TenantProvisioningService::class)->ensureOwnerRole($tenant);
            DB::table('user_roles')->insert([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'role_id' => $role->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $tenants->push($tenant);
            $headOffices->push($headOffice);
        }

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('tenant.context.index'));

        $this->get(route('tenant.context.index'))
            ->assertOk()
            ->assertSee('Tenant workspace-a')
            ->assertSee('Tenant workspace-b');

        $this->post(route('tenant.context.store'), ['tenant_id' => $tenants[1]->id])
            ->assertRedirect(route('tenant.dashboard'))
            ->assertSessionHas('active_tenant_id', $tenants[1]->id)
            ->assertSessionHas('active_branch_id', $headOffices[1]->id);
        $this->get(route('tenant.dashboard'))->assertOk()->assertSee('Company workspace-b')->assertDontSee('Company workspace-a');
    }

    public function test_tenant_user_cannot_access_platform_tenant_management(): void
    {
        $this->seed(ErpAccessControlSeeder::class);
        $tenantUser = User::factory()->create(['is_admin' => false]);
        $this->actingAs($tenantUser);

        $this->get(route('platform.tenants.index'))->assertForbidden();
        $this->get(route('platform.tenants.create'))->assertForbidden();
        $this->post(route('platform.tenants.store'), [
            'name' => 'Unauthorized',
            'code' => 'unauthorized',
        ])->assertForbidden();
        $this->assertDatabaseMissing('tenants', ['slug' => 'unauthorized']);
    }

    public function test_platform_user_without_super_admin_role_cannot_manage_tenants(): void
    {
        $this->seed(ErpAccessControlSeeder::class);
        $support = User::factory()->create(['is_admin' => false]);
        $role = PlatformRole::query()->where('code', 'platform-support-admin')->firstOrFail();
        $support->platformRoles()->attach($role->id);

        $this->actingAs($support)
            ->get(route('platform.tenants.index'))
            ->assertForbidden();
    }

    public function test_company_codes_are_unique_per_tenant_not_globally(): void
    {
        $admin = $this->platformSuperAdmin();
        $tenantA = Tenant::query()->create(['name' => 'Tenant A', 'slug' => 'tenant-a-codes']);
        $tenantB = Tenant::query()->create(['name' => 'Tenant B', 'slug' => 'tenant-b-codes']);
        $this->actingAs($admin);

        $this->post(route('platform.tenants.companies.store', $tenantA), [
            'company_code' => 'SHARED-CODE',
            'name' => 'Tenant A Company',
        ])->assertRedirect();

        $this->post(route('platform.tenants.companies.store', $tenantA), [
            'company_code' => 'SHARED-CODE',
            'name' => 'Duplicate Company',
        ])->assertSessionHasErrors('company_code');

        $this->post(route('platform.tenants.companies.store', $tenantB), [
            'company_code' => 'SHARED-CODE',
            'name' => 'Tenant B Company',
        ])->assertRedirect();

        $this->assertDatabaseHas('companies', ['tenant_id' => $tenantA->id, 'company_code' => 'SHARED-CODE']);
        $this->assertDatabaseHas('companies', ['tenant_id' => $tenantB->id, 'company_code' => 'SHARED-CODE']);
    }

    public function test_branch_and_warehouse_codes_are_unique_per_tenant(): void
    {
        $tenantA = Tenant::query()->create(['name' => 'Branch Tenant A', 'slug' => 'branch-tenant-a']);
        $tenantB = Tenant::query()->create(['name' => 'Branch Tenant B', 'slug' => 'branch-tenant-b']);
        $companyA = $tenantA->companies()->create(['company_code' => 'CA', 'name' => 'Company A']);
        $companyB = $tenantB->companies()->create(['company_code' => 'CB', 'name' => 'Company B']);

        $branchA = $companyA->branches()->create([
            'branch_code' => 'BR-SHARED',
            'branch_name' => 'Branch A',
            'branch_type' => 'other',
        ]);
        $branchB = $companyB->branches()->create([
            'branch_code' => 'BR-SHARED',
            'branch_name' => 'Branch B',
            'branch_type' => 'other',
        ]);

        $this->assertSame($tenantA->id, $branchA->tenant_id);
        $this->assertSame($tenantB->id, $branchB->tenant_id);

        $warehouseA = $branchA->warehouses()->create([
            'warehouse_code' => 'WH-SHARED',
            'warehouse_name' => 'Warehouse A',
        ]);
        $warehouseB = $branchB->warehouses()->create([
            'warehouse_code' => 'WH-SHARED',
            'warehouse_name' => 'Warehouse B',
        ]);
        $this->assertSame($tenantA->id, $warehouseA->tenant_id);
        $this->assertSame($tenantB->id, $warehouseB->tenant_id);

        try {
            $companyA->branches()->create([
                'branch_code' => 'BR-SHARED',
                'branch_name' => 'Duplicate Branch',
                'branch_type' => 'other',
            ]);
            $this->fail('Duplicate branch code within one tenant should fail.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        try {
            $branchA->warehouses()->create([
                'warehouse_code' => 'WH-SHARED',
                'warehouse_name' => 'Duplicate Warehouse',
            ]);
            $this->fail('Duplicate warehouse code within one tenant should fail.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    private function platformSuperAdmin(): User
    {
        $this->seed(ErpAccessControlSeeder::class);
        $user = User::factory()->create(['is_admin' => false]);
        $role = PlatformRole::query()->where('code', 'platform-super-admin')->firstOrFail();
        $user->platformRoles()->attach($role->id);

        return $user;
    }
}
