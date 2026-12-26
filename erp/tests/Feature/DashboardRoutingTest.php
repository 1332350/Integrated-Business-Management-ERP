<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantProvisioningService;
use Database\Seeders\ErpAccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ErpAccessControlSeeder::class);
    }

    public function test_guests_are_sent_to_login_from_root_and_dashboard(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_platform_super_admin_is_sent_to_the_platform_dashboard(): void
    {
        $admin = $this->platformSuperAdmin();

        $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('platform.dashboard'));

        $this->get('/dashboard')->assertRedirect(route('platform.dashboard'));

        auth()->logout();

        $this->actingAs($admin)
            ->get('/')
            ->assertRedirect(route('platform.dashboard'));
    }

    public function test_tenant_company_owner_is_sent_to_its_company_workspace(): void
    {
        [$tenant, $owner] = $this->tenantOwner('owner-workspace', withCompany: true);

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertRedirect(route('tenant.dashboard'))
            ->assertSessionHas('active_tenant_id', $tenant->id);

        $this->get('/dashboard')->assertRedirect(route('tenant.dashboard'));

        $this->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertSee('Owner Company');
    }

    public function test_tenant_without_a_company_is_sent_to_safe_workspace_access(): void
    {
        [, $owner] = $this->tenantOwner('unconfigured-workspace', withCompany: false);

        $this->actingAs($owner)
            ->get('/')
            ->assertRedirect(route('account.access'));

        $this->get(route('account.access'))
            ->assertOk()
            ->assertSee('Workspace access is unavailable');
    }

    public function test_tenant_user_with_multiple_memberships_is_sent_to_tenant_selection(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        foreach (['workspace-one', 'workspace-two'] as $slug) {
            Tenant::query()->create(['name' => $slug, 'slug' => $slug])
                ->memberships()->create(['user_id' => $user->id, 'status' => 'active']);
        }

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('tenant.context.index'));

        $this->get(route('tenant.context.index'))
            ->assertOk()
            ->assertSee('Select a workspace');
    }

    public function test_user_without_a_valid_membership_gets_a_safe_access_response(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        Tenant::query()->create(['name' => 'Suspended Workspace', 'slug' => 'suspended-workspace'])
            ->memberships()->create(['user_id' => $user->id, 'status' => 'suspended']);

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('account.access'));

        $this->get(route('account.access'))
            ->assertOk()
            ->assertSee('Contact your platform or organization administrator');
    }

    public function test_legacy_administrator_keeps_the_legacy_dashboard_without_tenant_access(): void
    {
        $legacyAdmin = User::factory()->create(['is_admin' => true]);

        $this->post(route('login.store'), [
            'email' => $legacyAdmin->email,
            'password' => 'password',
        ])->assertRedirect(route('erp.dashboard'));

        $this->get('/dashboard')->assertRedirect(route('erp.dashboard'));

        $this->get(route('erp.dashboard'))
            ->assertOk()
            ->assertSee('Company &amp; Branch Management', false);

        $tenant = Tenant::query()->create(['name' => 'Private Tenant', 'slug' => 'private-tenant']);
        $tenant->memberships()->create(['user_id' => $legacyAdmin->id, 'status' => 'active']);

        $this->get(route('tenant.dashboard'))->assertForbidden();
    }

    public function test_platform_and_tenant_permissions_remain_separate(): void
    {
        $platformAdmin = $this->platformSuperAdmin();
        [$tenant, $tenantUser] = $this->tenantOwner('permission-boundary', withCompany: true);

        $this->actingAs($platformAdmin)->get(route('tenant.dashboard'))->assertForbidden();
        $this->actingAs($tenantUser)->get(route('platform.dashboard'))->assertForbidden();

        $unauthorizedTenantUser = User::factory()->create(['is_admin' => false]);
        $tenant->memberships()->create(['user_id' => $unauthorizedTenantUser->id, 'status' => 'active']);

        $this->actingAs($unauthorizedTenantUser)->get(route('tenant.dashboard'))->assertForbidden();
    }

    public function test_platform_user_without_dashboard_permission_uses_an_authorized_landing_page(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $role = PlatformRole::query()->create([
            'name' => 'Tenant Viewer',
            'code' => 'platform-tenant-viewer',
            'is_active' => true,
        ]);
        $permission = Permission::query()->where('code', 'platform.tenants.view')->firstOrFail();
        $role->permissions()->attach($permission);
        $user->platformRoles()->attach($role->id);

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('platform.tenants.index'));
    }

    public function test_authorized_tenant_user_can_access_the_company_dashboard(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Authorized Tenant', 'slug' => 'authorized-tenant']);
        $tenant->companies()->create([
            'company_code' => 'AUT',
            'name' => 'Authorized Company',
        ]);
        $user = User::factory()->create(['is_admin' => false]);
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

        $this->actingAs($user)
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertSee('Authorized Company');
    }

    public function test_platform_login_respects_an_authorized_intended_platform_url(): void
    {
        $admin = $this->platformSuperAdmin();

        $this->withSession(['url.intended' => route('platform.dashboard')])
            ->post(route('login.store'), [
                'email' => $admin->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('platform.dashboard'));
    }

    public function test_tenant_login_rejects_an_unauthorized_platform_intended_url(): void
    {
        [$tenant, $owner] = $this->tenantOwner('safe-owner-workspace', withCompany: true);

        $this->withSession(['url.intended' => route('platform.dashboard')])
            ->post(route('login.store'), [
                'email' => $owner->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('tenant.dashboard'))
            ->assertSessionHas('active_tenant_id', $tenant->id);
    }

    public function test_expired_tenant_context_is_not_used(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Expired Workspace', 'slug' => 'expired-workspace']);
        $user = User::factory()->create(['is_admin' => false]);
        $tenant->memberships()->create([
            'user_id' => $user->id,
            'status' => 'active',
            'account_expires_at' => now()->subDay(),
        ]);

        $this->withSession(['active_tenant_id' => $tenant->id])
            ->actingAs($user)
            ->get('/')
            ->assertRedirect(route('account.access'));

        $this->get(route('tenant.context.index'))
            ->assertRedirect(route('account.access'));
    }

    private function platformSuperAdmin(): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $role = PlatformRole::query()->where('code', 'platform-super-admin')->firstOrFail();
        $user->platformRoles()->attach($role->id);

        return $user;
    }

    /**
     * @return array{Tenant, User}
     */
    private function tenantOwner(string $slug, bool $withCompany): array
    {
        $tenant = Tenant::query()->create(['name' => $slug, 'slug' => $slug]);
        $user = User::factory()->create(['is_admin' => false]);

        $tenant->memberships()->create([
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        if ($withCompany) {
            $tenant->companies()->create([
                'company_code' => strtoupper(str_replace('-', '', $slug)),
                'name' => 'Owner Company',
            ]);
        }

        $role = app(TenantProvisioningService::class)->ensureOwnerRole($tenant);
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenant, $user];
    }
}
