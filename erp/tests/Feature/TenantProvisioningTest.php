<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\TenantProvisioningService;
use Database\Seeders\ErpAccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_provisioning_maps_only_the_named_company_and_owner(): void
    {
        $this->seed(ErpAccessControlSeeder::class);
        $company = Company::query()->create([
            'company_code' => 'LEGACY-01',
            'name' => 'Legacy Company Profile',
        ]);
        $owner = User::factory()->create(['is_admin' => false]);

        $tenant = app(TenantProvisioningService::class)->provision(
            $company,
            $owner,
            'Legacy Customer',
            'legacy-customer',
        );

        $this->assertSame($tenant->id, $company->fresh()->tenant_id);
        $this->assertDatabaseHas('tenant_memberships', [
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('roles', [
            'tenant_id' => $tenant->id,
            'code' => 'company-owner',
            'is_owner_role' => true,
            'is_protected' => true,
        ]);
        $this->assertFalse($owner->platformRoles()->exists());
        $this->assertTrue(app(PermissionService::class)->allows($owner, $tenant, 'roles.assign_permissions'));

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertRedirect(route('tenant.dashboard'));

        $this->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertSee('Legacy Customer')
            ->assertSee('Legacy Company Profile');
    }

    public function test_a_company_cannot_be_reassigned_to_a_second_tenant(): void
    {
        $this->seed(ErpAccessControlSeeder::class);
        $company = Company::query()->create([
            'company_code' => 'BOUND-01',
            'name' => 'Bound Company',
        ]);
        $firstOwner = User::factory()->create();
        $secondOwner = User::factory()->create();
        app(TenantProvisioningService::class)->provision($company, $firstOwner, 'First Tenant', 'first-tenant');

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(TenantProvisioningService::class)->provision($company->fresh(), $secondOwner, 'Second Tenant', 'second-tenant');
    }
}
