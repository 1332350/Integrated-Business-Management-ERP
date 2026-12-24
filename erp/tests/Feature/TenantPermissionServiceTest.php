<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantPermissionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_permissions_merge_across_active_roles_and_are_tenant_scoped(): void
    {
        [$tenant, $user, $permissions] = $this->tenantUserAndPermissions();
        $firstRole = $this->role($tenant, 'branch-manager');
        $secondRole = $this->role($tenant, 'purchasing-viewer');
        $this->assignRole($tenant, $user, $firstRole);
        $this->assignRole($tenant, $user, $secondRole);
        $firstRole->permissions()->attach($permissions['branches.view']->id);
        $secondRole->permissions()->attach($permissions['purchasing.purchase_orders.view']->id);

        $service = app(PermissionService::class);

        $this->assertTrue($service->allows($user, $tenant, 'branches.view'));
        $this->assertTrue($service->allows($user, $tenant, 'purchasing.purchase_orders.view'));
        $this->assertFalse($service->allows($user, Tenant::query()->create([
            'name' => 'Other Tenant',
            'slug' => 'other-tenant',
        ]), 'branches.view'));
    }

    public function test_explicit_deny_overrides_role_allow_and_allow_can_grant_an_unassigned_permission(): void
    {
        [$tenant, $user, $permissions] = $this->tenantUserAndPermissions();
        $role = $this->role($tenant, 'accountant');
        $this->assignRole($tenant, $user, $role);
        $role->permissions()->attach($permissions['branches.view']->id);

        DB::table('user_permission_overrides')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'permission_id' => $permissions['branches.view']->id,
            'effect' => 'deny',
            'reason' => 'Restricted during review.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_permission_overrides')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'permission_id' => $permissions['purchasing.purchase_orders.view']->id,
            'effect' => 'allow',
            'reason' => 'Temporary purchasing assignment.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(PermissionService::class);
        $this->assertFalse($service->allows($user, $tenant, 'branches.view'));
        $this->assertTrue($service->allows($user, $tenant, 'purchasing.purchase_orders.view'));
        $this->assertEqualsCanonicalizing(
            ['purchasing.purchase_orders.view'],
            $service->effectiveCodes($user, $tenant),
        );
    }

    public function test_owner_protected_permission_cannot_be_denied_by_override(): void
    {
        [$tenant, $user, $permissions] = $this->tenantUserAndPermissions();
        $role = $this->role($tenant, 'company-owner', ['is_owner_role' => true]);
        $this->assignRole($tenant, $user, $role);
        $permission = Permission::query()->create([
            'permission_module_id' => $permissions['branches.view']->permission_module_id,
            'scope' => 'tenant',
            'code' => 'company.ownership.transfer',
            'name' => 'Transfer company ownership',
            'action' => 'manage',
            'is_owner_protected' => true,
        ]);
        DB::table('user_permission_overrides')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'permission_id' => $permission->id,
            'effect' => 'deny',
            'reason' => 'Owner protections cannot be overridden.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(PermissionService::class);
        $this->assertTrue($service->allows($user, $tenant, 'company.ownership.transfer'));
        $this->assertContains('company.ownership.transfer', $service->effectiveCodes($user, $tenant));
    }

    private function tenantUserAndPermissions(): array
    {
        $tenant = Tenant::query()->create([
            'name' => 'Test Tenant',
            'slug' => 'test-tenant',
        ]);
        $user = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $user->id, 'status' => 'active']);
        $module = PermissionModule::query()->create([
            'scope' => 'tenant',
            'code' => 'core',
            'name' => 'Core',
        ]);
        $permissions = [];

        foreach (['branches.view', 'purchasing.purchase_orders.view'] as $code) {
            $permissions[$code] = Permission::query()->create([
                'permission_module_id' => $module->id,
                'scope' => 'tenant',
                'code' => $code,
                'name' => $code,
                'action' => 'view',
            ]);
        }

        return [$tenant, $user, $permissions];
    }

    private function role(Tenant $tenant, string $code, array $attributes = []): Role
    {
        return Role::query()->create(array_merge([
            'tenant_id' => $tenant->id,
            'name' => str($code)->headline()->toString(),
            'code' => $code,
        ], $attributes));
    }

    private function assignRole(Tenant $tenant, User $user, Role $role): void
    {
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
