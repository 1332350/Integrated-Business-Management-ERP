<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\RoleTemplate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\RoleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RoleServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_restricted_role_permission_changes_require_a_reason_and_are_audited(): void
    {
        [$tenant, $owner, $ownerRole, $permissions] = $this->ownerContext();
        $role = Role::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Purchasing Viewer',
            'code' => 'purchasing-viewer',
        ]);

        try {
            app(RoleService::class)->syncPermissions($tenant, $owner, $role, [$permissions['purchasing.purchase_orders.approve']->id]);
            $this->fail('Expected a reason to be required for restricted permission changes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reason', $exception->errors());
        }

        app(RoleService::class)->syncPermissions(
            $tenant,
            $owner,
            $role,
            [$permissions['purchasing.purchase_orders.approve']->id],
            'Approved for purchasing cover.',
        );

        $this->assertDatabaseHas('role_permissions', [
            'role_id' => $role->id,
            'permission_id' => $permissions['purchasing.purchase_orders.approve']->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'actor_user_id' => $owner->id,
            'action' => 'role.permissions.updated',
            'reason' => 'Approved for purchasing cover.',
        ]);
        $this->assertTrue($ownerRole->is_owner_role);
    }

    public function test_actor_cannot_assign_a_role_with_permissions_the_actor_does_not_hold(): void
    {
        [$tenant, $owner, $ownerRole, $permissions] = $this->ownerContext();
        $limitedUser = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $limitedUser->id, 'status' => 'active']);
        $limitedRole = Role::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Limited',
            'code' => 'limited',
        ]);
        $limitedRole->permissions()->attach($permissions['users.assign_roles']->id);
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $limitedUser->id,
            'role_id' => $limitedRole->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $restrictedRole = Role::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Settings Administrator',
            'code' => 'settings-admin',
        ]);
        $restrictedRole->permissions()->attach($permissions['system_settings.manage_settings']->id);
        $targetUser = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $targetUser->id, 'status' => 'active']);

        $this->expectException(AuthorizationException::class);
        app(RoleService::class)->assign($tenant, $limitedUser, $targetUser, $restrictedRole);
    }

    public function test_final_active_company_owner_cannot_be_removed(): void
    {
        [$tenant, $owner, $ownerRole] = $this->ownerContext();

        try {
            app(RoleService::class)->remove($tenant, $owner, $owner, $ownerRole);
            $this->fail('The final active Company Owner must be protected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $successor = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $successor->id, 'status' => 'active']);
        app(RoleService::class)->assign($tenant, $owner, $successor, $ownerRole);
        app(RoleService::class)->remove($tenant, $owner, $owner, $ownerRole);

        $this->assertDatabaseMissing('user_roles', [
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
        ]);
        $this->assertDatabaseHas('user_roles', [
            'tenant_id' => $tenant->id,
            'user_id' => $successor->id,
            'role_id' => $ownerRole->id,
        ]);
    }

    public function test_company_owner_template_cannot_be_created_through_tenant_role_management(): void
    {
        [$tenant, $owner] = $this->ownerContext();
        $template = RoleTemplate::query()->create([
            'code' => 'company-owner',
            'name' => 'Company Owner',
            'permission_codes' => ['*'],
            'is_system' => true,
        ]);

        $this->expectException(AuthorizationException::class);
        app(RoleService::class)->create($tenant, $owner, [
            'name' => 'Owner',
            'code' => 'company-owner-copy',
        ], $template);
    }

    public function test_role_duplication_copies_delegable_permissions_and_activation_changes_are_audited(): void
    {
        [$tenant, $owner, , $permissions] = $this->ownerContext();
        $source = $tenant->roles()->create([
            'name' => 'Accountant',
            'code' => 'accountant',
        ]);
        $source->permissions()->attach($permissions['users.view']->id);

        $copy = app(RoleService::class)->duplicate($tenant, $owner, $source, [
            'name' => 'Accountant Copy',
            'code' => 'accountant-copy',
        ]);

        $this->assertSame([$permissions['users.view']->id], $copy->permissions->modelKeys());
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'action' => 'role.duplicated',
            'target_id' => $copy->id,
        ]);

        app(RoleService::class)->setActive($tenant, $owner, $copy, false);
        $this->assertFalse($copy->fresh()->is_active);
        app(RoleService::class)->setActive($tenant, $owner, $copy->fresh(), true);
        $this->assertTrue($copy->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'action' => 'role.deactivated',
            'target_id' => $copy->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'action' => 'role.activated',
            'target_id' => $copy->id,
        ]);
    }

    public function test_role_duplication_rejects_permissions_the_actor_cannot_delegate(): void
    {
        [$tenant, , , $permissions] = $this->ownerContext();
        $limitedActor = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $limitedActor->id, 'status' => 'active']);
        $limitedRole = $tenant->roles()->create([
            'name' => 'Role Creator',
            'code' => 'role-creator',
        ]);
        $limitedRole->permissions()->attach([
            $permissions['roles.create']->id,
            $permissions['roles.assign_permissions']->id,
        ]);
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $limitedActor->id,
            'role_id' => $limitedRole->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $source = $tenant->roles()->create([
            'name' => 'Settings Administrator',
            'code' => 'settings-administrator',
        ]);
        $source->permissions()->attach($permissions['system_settings.manage_settings']->id);

        $this->expectException(AuthorizationException::class);
        app(RoleService::class)->duplicate($tenant, $limitedActor, $source, [
            'name' => 'Settings Copy',
            'code' => 'settings-copy',
        ]);
    }

    private function ownerContext(): array
    {
        $tenant = Tenant::query()->create([
            'name' => 'Test Tenant',
            'slug' => 'role-service-tenant',
        ]);
        $owner = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $owner->id, 'status' => 'active']);
        $module = PermissionModule::query()->create([
            'scope' => 'tenant',
            'code' => 'test',
            'name' => 'Test',
        ]);
        $permissionCodes = [
            'roles.create',
            'roles.edit',
            'roles.delete',
            'roles.assign_permissions',
            'users.assign_roles',
            'users.owner.transfer',
            'users.view',
            'purchasing.purchase_orders.approve',
            'system_settings.manage_settings',
        ];
        $permissions = [];

        foreach ($permissionCodes as $code) {
            $permissions[$code] = Permission::query()->create([
                'permission_module_id' => $module->id,
                'scope' => 'tenant',
                'code' => $code,
                'name' => $code,
                'action' => str($code)->afterLast('.')->toString(),
                'is_restricted' => str($code)->contains(['assign', 'approve', 'manage_settings']),
                'is_owner_protected' => $code === 'users.owner.transfer',
            ]);
        }

        $ownerRole = Role::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Company Owner',
            'code' => 'company-owner',
            'is_system' => true,
            'is_protected' => true,
            'is_owner_role' => true,
        ]);
        $ownerRole->permissions()->attach(array_map(
            fn (Permission $permission) => $permission->id,
            array_values($permissions),
        ));
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenant, $owner, $ownerRole, $permissions];
    }
}
