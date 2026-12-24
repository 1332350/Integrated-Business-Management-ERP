<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoleManagementUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_administrator_can_create_a_role_and_open_its_permission_matrix(): void
    {
        [$tenant, $administrator, $availablePermissions] = $this->roleAdministrator();
        $response = $this->actingAs($administrator)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->post(route('roles.store'), [
                'name' => 'Branch Analyst',
                'code' => 'branch-analyst',
                'category' => 'Operations',
                'description' => 'Read-only branch analysis.',
            ]);

        $role = Role::query()->where('tenant_id', $tenant->id)->where('code', 'branch-analyst')->firstOrFail();
        $response->assertRedirect(route('roles.permissions.edit', $role));

        $this->get(route('roles.permissions.edit', $role))
            ->assertOk()
            ->assertSee('Permission Matrix')
            ->assertSee('Branches')
            ->assertSee('Select all')
            ->assertSee('branches.view');

        $this->put(route('roles.permissions.update', $role), [
            'permission_ids' => [$availablePermissions['branches.view']->id],
        ])->assertRedirect(route('roles.show', $role));

        $this->assertDatabaseHas('role_permissions', [
            'role_id' => $role->id,
            'permission_id' => $availablePermissions['branches.view']->id,
        ]);
        $this->get(route('roles.show', $role))
            ->assertOk()
            ->assertSee('Branch Analyst')
            ->assertSee('branches.view');
    }

    public function test_user_without_tenant_permission_cannot_view_roles(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'Restricted Tenant',
            'slug' => 'restricted-tenant',
        ]);
        $user = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $user->id, 'status' => 'active']);

        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('roles.index'))
            ->assertForbidden();
    }

    public function test_role_ids_from_other_tenants_are_not_resolvable_in_the_current_tenant(): void
    {
        [$tenant, $administrator] = $this->roleAdministrator();
        $otherTenant = Tenant::query()->create([
            'name' => 'Other Tenant',
            'slug' => 'other-role-tenant',
        ]);
        $otherRole = $otherTenant->roles()->create([
            'name' => 'Other Tenant Role',
            'code' => 'other-role',
        ]);

        $this->actingAs($administrator)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('roles.show', $otherRole))
            ->assertNotFound();
    }

    public function test_role_can_be_duplicated_and_activated_from_its_details_page(): void
    {
        [$tenant, $administrator, $availablePermissions] = $this->roleAdministrator();
        $source = $tenant->roles()->create([
            'name' => 'Branch Analyst',
            'code' => 'branch-analyst-source',
        ]);
        $source->permissions()->attach($availablePermissions['branches.view']->id);
        $session = $this->actingAs($administrator)->withSession(['active_tenant_id' => $tenant->id]);

        $session->post(route('roles.duplicate', $source), [
            'name' => 'Branch Analyst Copy',
            'code' => 'branch-analyst-copy',
        ])->assertRedirect();

        $copy = Role::query()->where('tenant_id', $tenant->id)->where('code', 'branch-analyst-copy')->firstOrFail();
        $this->assertDatabaseHas('role_permissions', [
            'role_id' => $copy->id,
            'permission_id' => $availablePermissions['branches.view']->id,
        ]);

        $session->post(route('roles.status', $copy), ['is_active' => '0'])
            ->assertRedirect();
        $this->assertFalse($copy->fresh()->is_active);

        $session->get(route('roles.show', $copy))
            ->assertOk()
            ->assertSee('Duplicate role')
            ->assertSee('Activate role');
    }

    private function roleAdministrator(): array
    {
        $tenant = Tenant::query()->create([
            'name' => 'Role UI Tenant',
            'slug' => 'role-ui-tenant',
        ]);
        $administrator = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $administrator->id, 'status' => 'active']);
        $roleModule = PermissionModule::query()->create([
            'scope' => 'tenant',
            'code' => 'roles',
            'name' => 'Roles',
        ]);
        $branchModule = PermissionModule::query()->create([
            'scope' => 'tenant',
            'code' => 'branches',
            'name' => 'Branches',
        ]);
        $codes = [
            'roles.view',
            'roles.create',
            'roles.edit',
            'roles.delete',
            'roles.assign_permissions',
            'branches.view',
        ];
        $permissions = [];

        foreach ($codes as $code) {
            $permissions[$code] = Permission::query()->create([
                'permission_module_id' => $code === 'branches.view' ? $branchModule->id : $roleModule->id,
                'scope' => 'tenant',
                'code' => $code,
                'name' => $code,
                'action' => str($code)->afterLast('.')->toString(),
            ]);
        }

        $role = $tenant->roles()->create([
            'name' => 'Role Administrator',
            'code' => 'role-administrator',
        ]);
        $role->permissions()->attach(array_map(
            fn (Permission $permission) => $permission->id,
            array_values($permissions),
        ));
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $administrator->id,
            'role_id' => $role->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenant, $administrator, $permissions];
    }
}
