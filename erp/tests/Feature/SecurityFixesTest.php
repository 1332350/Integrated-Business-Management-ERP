<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserSecuritySetting;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class SecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_user_can_view_branch_but_read_only_user_cannot_update_it(): void
    {
        [$tenant, $user, $branch] = $this->locationFixture(false);

        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('branches.show', $branch))
            ->assertOk();

        $this->put(route('branches.update', $branch), $this->branchPayload($branch))
            ->assertForbidden();
    }

    public function test_cross_tenant_branch_is_not_resolvable(): void
    {
        [$tenant, $user] = $this->locationFixture(false);
        $otherTenant = Tenant::query()->create(['name' => 'Other', 'slug' => 'branch-other']);
        $otherCompany = Company::query()->create([
            'company_code' => 'OTH',
            'name' => 'Other Company',
        ]);
        $otherCompany->tenant()->associate($otherTenant)->save();
        $otherBranch = $otherCompany->branches()->create([
            'branch_code' => 'OTH-BR',
            'branch_name' => 'Other Branch',
            'branch_type' => 'retail_shop',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('branches.show', $otherBranch))
            ->assertNotFound();
    }

    public function test_assigned_user_can_view_warehouse_but_read_only_user_cannot_update_it(): void
    {
        [$tenant, $user, $branch, $warehouse] = $this->locationFixture(true);

        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('warehouses.show', $warehouse))
            ->assertOk();

        $this->put(route('warehouses.update', $warehouse), $this->warehousePayload($warehouse, $branch))
            ->assertForbidden();
    }

    public function test_cross_tenant_warehouse_is_not_resolvable(): void
    {
        [$tenant, $user] = $this->locationFixture(true);
        $otherTenant = Tenant::query()->create(['name' => 'Other Warehouse', 'slug' => 'warehouse-other']);
        $otherCompany = Company::query()->create([
            'company_code' => 'OWH',
            'name' => 'Other Warehouse Company',
        ]);
        $otherCompany->tenant()->associate($otherTenant)->save();
        $otherBranch = $otherCompany->branches()->create([
            'branch_code' => 'OWH-BR',
            'branch_name' => 'Other Warehouse Branch',
            'branch_type' => 'warehouse',
            'is_active' => true,
        ]);
        $otherWarehouse = $otherBranch->warehouses()->create([
            'warehouse_code' => 'OWH-WH',
            'warehouse_name' => 'Other Warehouse',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('warehouses.show', $otherWarehouse))
            ->assertNotFound();
    }

    public function test_valid_password_reset_token_updates_password_without_changing_roles(): void
    {
        $user = User::factory()->create(['password' => 'OldPassword123']);
        $tenant = Tenant::query()->create(['name' => 'Reset Tenant', 'slug' => 'reset-tenant']);
        $tenant->memberships()->create(['user_id' => $user->id, 'status' => 'active']);
        $role = $tenant->roles()->create(['name' => 'Reset Role', 'code' => 'reset-role']);
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = Password::createToken($user);
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewSecurePassword123',
            'password_confirmation' => 'NewSecurePassword123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewSecurePassword123', $user->fresh()->password));
        $this->assertDatabaseHas('user_roles', [
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
        ]);
    }

    public function test_invalid_password_reset_token_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'NewSecurePassword123',
            'password_confirmation' => 'NewSecurePassword123',
        ])->assertSessionHasErrors('email');
    }

    public function test_password_reset_policy_is_enforced(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
    }

    public function test_expired_password_reset_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->update(['created_at' => now()->subHours(2)]);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewSecurePassword123',
            'password_confirmation' => 'NewSecurePassword123',
        ])->assertSessionHasErrors('email');
    }

    public function test_forced_password_change_blocks_normal_pages_and_change_clears_flag(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Lifecycle', 'slug' => 'lifecycle']);
        $user = User::factory()->create(['password' => 'OldPassword123']);
        $membership = $tenant->memberships()->create([
            'user_id' => $user->id,
            'status' => 'active',
            'force_password_change' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertRedirect(route('password.change'));

        $this->put(route('password.change.update'), [
            'current_password' => 'OldPassword123',
            'password' => 'ChangedSecurePassword123',
            'password_confirmation' => 'ChangedSecurePassword123',
        ])->assertRedirect(route('account.access'));

        $this->assertFalse((bool) $membership->fresh()->force_password_change);
        $this->assertTrue(Hash::check('ChangedSecurePassword123', $user->fresh()->password));
    }

    public function test_expired_password_requires_change_but_non_expired_password_is_allowed(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Expiry', 'slug' => 'expiry']);
        $user = User::factory()->create(['password' => 'OldPassword123']);
        $tenant->memberships()->create(['user_id' => $user->id, 'status' => 'active']);
        UserSecuritySetting::query()->create([
            'user_id' => $user->id,
            'password_changed_at' => now()->subDays(100),
            'password_expires_at' => now()->subDay(),
        ]);

        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertRedirect(route('password.change'));

        $this->put(route('password.change.update'), [
            'current_password' => 'OldPassword123',
            'password' => 'FreshSecurePassword123',
            'password_confirmation' => 'FreshSecurePassword123',
        ])->assertRedirect();

        $this->actingAs($user->fresh())
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('password.change'))
            ->assertOk();
    }

    public function test_logout_all_revokes_every_session_and_unauthorized_user_cannot_revoke_another_user(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Sessions', 'slug' => 'sessions']);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $tenant->memberships()->createMany([
            ['user_id' => $user->id, 'status' => 'active'],
            ['user_id' => $other->id, 'status' => 'active'],
        ]);

        $user->sessions()->create([
            'tenant_id' => $tenant->id,
            'session_hash' => hash('sha256', 'session-one'),
        ]);
        $other->sessions()->create([
            'tenant_id' => $tenant->id,
            'session_hash' => hash('sha256', 'session-other'),
        ]);

        $this->actingAs($user)->post(route('logout-all'))->assertRedirect(route('login'));
        $this->assertDatabaseMissing('user_sessions', [
            'user_id' => $user->id,
            'revoked_at' => null,
        ]);
        $this->assertNull($other->sessions()->whereNull('revoked_at')->first()?->revoked_at);
    }

    public function test_unauthorized_user_cannot_revoke_another_users_session(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Session Security', 'slug' => 'session-security']);
        $actor = User::factory()->create();
        $target = User::factory()->create();
        $tenant->memberships()->createMany([
            ['user_id' => $actor->id, 'status' => 'active'],
            ['user_id' => $target->id, 'status' => 'active'],
        ]);
        $session = $target->sessions()->create([
            'tenant_id' => $tenant->id,
            'session_hash' => hash('sha256', 'protected-session'),
        ]);

        $this->actingAs($actor)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->delete(route('users.sessions.revoke', [$target, $session]))
            ->assertForbidden();
        $this->assertNull($session->fresh()->revoked_at);
    }

    private function locationFixture(bool $warehouse): array
    {
        $tenant = Tenant::query()->create(['name' => 'Location Tenant', 'slug' => 'location-'.uniqid()]);
        $user = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $user->id, 'status' => 'active']);

        $module = PermissionModule::query()->create([
            'scope' => 'tenant',
            'code' => 'security-location'.uniqid(),
            'name' => 'Security Locations',
        ]);
        $codes = $warehouse
            ? ['warehouses.view', 'warehouses.edit']
            : ['branches.view', 'branches.edit'];
        $role = $tenant->roles()->create([
            'name' => 'Read Only Location'.uniqid(),
            'code' => 'read-location-'.uniqid(),
        ]);
        foreach ($codes as $code) {
            $permission = Permission::query()->firstOrCreate([
                'scope' => 'tenant',
                'code' => $code,
            ], [
                'permission_module_id' => $module->id,
                'name' => $code,
                'action' => str($code)->afterLast('.')->toString(),
            ]);
            $role->permissions()->attach($permission->id);
        }
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $company = Company::query()->create([
            'company_code' => 'LOC'.uniqid(),
            'name' => 'Location Company',
        ]);
        $company->tenant()->associate($tenant)->save();
        $branch = $company->branches()->create([
            'branch_code' => 'LOC-BR-'.uniqid(),
            'branch_name' => 'Assigned Branch',
            'branch_type' => 'retail_shop',
            'is_active' => true,
        ]);

        if ($warehouse) {
            $warehouseModel = $branch->warehouses()->create([
                'warehouse_code' => 'LOC-WH-'.uniqid(),
                'warehouse_name' => 'Assigned Warehouse',
                'is_active' => true,
            ]);
            DB::table('user_access_policies')->insert([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'all_warehouses' => false,
                'all_warehouses_read_only' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('user_warehouse_access')->insert([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouseModel->id,
                'access_level' => 'read_only',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [$tenant, $user, $branch, $warehouseModel];
        }

        DB::table('user_access_policies')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'all_branches' => false,
            'all_branches_read_only' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'access_level' => 'read_only',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenant, $user, $branch];
    }

    private function branchPayload(Branch $branch): array
    {
        return [
            'branch_code' => $branch->branch_code,
            'branch_name' => $branch->branch_name,
            'branch_type' => $branch->branch_type,
            'address' => $branch->address,
            'contact_number' => $branch->contact_number,
            'email' => $branch->email,
            'branch_manager' => $branch->branch_manager,
            'opening_date' => $branch->opening_date?->toDateString(),
            'is_active' => 1,
        ];
    }

    private function warehousePayload(Warehouse $warehouse, Branch $branch): array
    {
        return [
            'warehouse_code' => $warehouse->warehouse_code,
            'warehouse_name' => $warehouse->warehouse_name,
            'branch_id' => $branch->id,
            'address' => $warehouse->address,
            'warehouse_manager' => $warehouse->warehouse_manager,
            'is_active' => 1,
        ];
    }
}
