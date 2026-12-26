<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserAccessPolicy;
use App\Models\Warehouse;
use App\Services\LocationAccessService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UserLocationAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_multiple_branches_defaults_and_warehouse_restrictions_are_enforced(): void
    {
        [$tenant, $owner, $target, $branch, $otherBranch, $warehouse, $otherWarehouse] = $this->locations();
        $service = app(LocationAccessService::class);

        $service->configureBranches(
            $tenant,
            $owner,
            $target,
            [$branch->id => 'manage', $otherBranch->id => 'read_only'],
            false,
            true,
            $otherBranch->id,
        );

        $service->configureWarehouses(
            $tenant,
            $owner,
            $target,
            [$warehouse->id => 'manage', $otherWarehouse->id => 'read_only'],
            false,
            true,
            $otherWarehouse->id,
        );

        $this->assertTrue($service->canAccessBranch($target, $tenant, $branch, true));
        $this->assertTrue($service->canAccessBranch($target, $tenant, $otherBranch));
        $this->assertFalse($service->canAccessBranch($target, $tenant, $otherBranch, true));
        $this->assertSame($otherBranch->id, UserAccessPolicy::query()
            ->where('tenant_id', $tenant->id)->where('user_id', $target->id)->value('default_branch_id'));
        $this->assertTrue($service->canAccessWarehouse($target, $tenant, $warehouse, true));
        $this->assertTrue($service->canAccessWarehouse($target, $tenant, $otherWarehouse));

        try {
            $service->configureBranches(
                $tenant,
                $owner,
                $target,
                [$branch->id => 'manage'],
                false,
                true,
                $otherBranch->id,
            );
            $this->fail('An unassigned default branch should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('default_branch_id', $exception->errors());
        }
    }

    public function test_branch_switch_is_restricted_to_assigned_branch_and_revocation_invalidates_context(): void
    {
        [$tenant, $owner, $target, $branch, $otherBranch] = $this->locations();
        $service = app(LocationAccessService::class);
        $service->configureBranches(
            $tenant,
            $owner,
            $target,
            [$branch->id => 'manage'],
            false,
            true,
            $branch->id,
        );
        $this->assertTrue($service->canAccessBranch($target, $tenant, $branch));

        $this->actingAs($target)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->post(route('context.branch'), ['branch_id' => $branch->id])
            ->assertRedirect()
            ->assertSessionHas('active_branch_id', $branch->id);

        $this->post(route('context.branch'), ['branch_id' => $otherBranch->id])
            ->assertForbidden();

        app(LocationAccessService::class)->configureBranches(
            $tenant,
            $owner,
            $target,
            [],
            false,
            true,
            null,
        );

        $this->assertFalse($service->canAccessBranch($target, $tenant, $branch));
        $this->get(route('tenant.context.index'))
            ->assertOk();
        $this->assertNull(session('active_branch_id'));
    }

    public function test_owner_can_assign_read_only_and_all_location_access_with_default_locations(): void
    {
        [$tenant, $owner, $target, $branch, $otherBranch, $warehouse, $otherWarehouse] = $this->locations();
        $service = app(LocationAccessService::class);

        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('users.branch-access.edit', $target))
            ->assertOk()
            ->assertSee($branch->branch_name);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])
            ->put(route('users.branch-access.update', $target), [
                'branch_access' => [$branch->id => 'read_only'],
                'default_branch_id' => $branch->id,
            ])->assertRedirect();
        $this->assertTrue($service->canAccessBranch($target, $tenant, $branch));
        $this->assertFalse($service->canAccessBranch($target, $tenant, $branch, true));
        $this->assertFalse($service->canAccessBranch($target, $tenant, $otherBranch));

        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])
            ->put(route('users.branch-access.update', $target), [
                'all_branches' => '1',
                'all_branches_read_only' => '0',
                'default_branch_id' => $otherBranch->id,
            ])->assertRedirect()->assertSessionHas('status', 'Branch access updated.');
        $this->assertDatabaseHas('user_access_policies', [
            'tenant_id' => $tenant->id,
            'user_id' => $target->id,
            'all_branches' => true,
            'all_branches_read_only' => false,
        ]);
        $this->assertTrue($service->canAccessBranch($target, $tenant, $otherBranch, true));

        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])
            ->put(route('users.warehouse-access.update', $target), [
                'warehouse_access' => [$warehouse->id => 'manage', $otherWarehouse->id => ''],
                'default_warehouse_id' => $warehouse->id,
            ])->assertRedirect();
        $this->assertTrue($service->canAccessWarehouse($target, $tenant, $warehouse, true));
        $this->assertFalse($service->canAccessWarehouse($target, $tenant, $otherWarehouse));

        $this->get(route('users.show', $target))->assertOk()->assertSee('Branch access')->assertSee('Warehouse access');
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'target_user_id' => $target->id,
            'action' => 'user.branch_access.changed',
        ]);
    }

    public function test_cross_tenant_locations_and_access_escalation_are_rejected(): void
    {
        [$tenant, $owner, $target, $branch] = $this->locations();
        $otherTenant = Tenant::query()->create(['name' => 'External Workspace', 'slug' => 'external-workspace']);
        $otherCompany = Company::query()->create(['company_code' => 'EXT-01', 'name' => 'External Company']);
        $otherCompany->tenant()->associate($otherTenant)->save();
        $externalBranch = $otherCompany->branches()->create([
            'branch_code' => 'EXT-BR',
            'branch_name' => 'External Branch',
            'is_active' => true,
        ]);

        try {
            app(LocationAccessService::class)->configureBranches(
                $tenant,
                $owner,
                $target,
                [$externalBranch->id => 'manage'],
                false,
                true,
                null,
            );
            $this->fail('Cross-tenant branch access should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_access', $exception->errors());
        }

        $manager = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $manager->id, 'status' => 'active']);
        $managerRole = $tenant->roles()->create([
            'name' => 'Location Access Manager',
            'code' => 'location-access-manager',
        ]);
        $managerRole->permissions()->attach(
            Permission::query()->whereIn('code', ['branches.manage_access', 'warehouses.manage_access'])->pluck('id'),
        );
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $manager->id,
            'role_id' => $managerRole->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        try {
            app(LocationAccessService::class)->configureBranches(
                $tenant,
                $manager,
                $target,
                [$branch->id => 'manage'],
                false,
                true,
                $branch->id,
            );
            $this->fail('A non-owner without location scope must not grant a new scope.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    private function locations(): array
    {
        $tenant = Tenant::query()->create(['name' => 'Location Workspace', 'slug' => 'location-workspace']);
        $owner = User::factory()->create();
        $target = User::factory()->create();
        $tenant->memberships()->createMany([
            ['user_id' => $owner->id, 'status' => 'active'],
            ['user_id' => $target->id, 'status' => 'active'],
        ]);
        $module = PermissionModule::query()->create([
            'scope' => 'tenant',
            'code' => 'location-access',
            'name' => 'Location Access',
        ]);
        $permissions = [];
        foreach (['branches.manage_access', 'warehouses.manage_access', 'users.view'] as $code) {
            $permissions[$code] = Permission::query()->create([
                'permission_module_id' => $module->id,
                'scope' => 'tenant',
                'code' => $code,
                'name' => $code,
                'action' => 'manage_access',
            ]);
        }
        $ownerRole = $tenant->roles()->create([
            'name' => 'Company Owner',
            'code' => 'company-owner',
            'is_system' => true,
            'is_protected' => true,
            'is_owner_role' => true,
        ]);
        $ownerRole->permissions()->attach(array_map(fn (Permission $permission) => $permission->id, array_values($permissions)));
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $company = Company::query()->create(['company_code' => 'LOC-01', 'name' => 'Location Company']);
        $company->tenant()->associate($tenant)->save();
        $branch = $company->branches()->create(['branch_code' => 'LOC-B1', 'branch_name' => 'Location Branch 1', 'is_active' => true]);
        $otherBranch = $company->branches()->create(['branch_code' => 'LOC-B2', 'branch_name' => 'Location Branch 2', 'is_active' => true]);
        $warehouse = $branch->warehouses()->create(['warehouse_code' => 'LOC-W1', 'warehouse_name' => 'Location Warehouse 1', 'is_active' => true]);
        $otherWarehouse = $otherBranch->warehouses()->create(['warehouse_code' => 'LOC-W2', 'warehouse_name' => 'Location Warehouse 2', 'is_active' => true]);

        return [$tenant, $owner, $target, $branch, $otherBranch, $warehouse, $otherWarehouse];
    }
}
