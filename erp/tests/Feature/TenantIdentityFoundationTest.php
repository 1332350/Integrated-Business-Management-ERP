<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIdentityFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_companies_remain_unassigned_until_explicitly_mapped(): void
    {
        $company = Company::query()->create([
            'company_code' => 'LEGACY-01',
            'name' => 'Legacy Company',
        ]);

        $this->assertNull($company->fresh()->tenant_id);
        $this->assertNull($company->tenant);
    }

    public function test_a_tenant_can_own_multiple_companies_and_have_multiple_members(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'Northwind Group',
            'slug' => 'northwind-group',
        ]);
        $companyA = Company::query()->create([
            'company_code' => 'NW-01',
            'name' => 'Northwind Retail',
        ]);
        $companyB = Company::query()->create([
            'company_code' => 'NW-02',
            'name' => 'Northwind Services',
        ]);
        $companyA->tenant()->associate($tenant)->save();
        $companyB->tenant()->associate($tenant)->save();

        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $tenant->memberships()->createMany([
            ['user_id' => $firstUser->id, 'status' => 'active'],
            ['user_id' => $secondUser->id, 'status' => 'invited'],
        ]);

        $this->assertCount(2, $tenant->companies);
        $this->assertCount(2, $tenant->memberships);
        $this->assertSame($tenant->id, $companyA->fresh()->tenant->id);
        $this->assertSame($tenant->id, $firstUser->tenants()->firstOrFail()->id);
        $this->assertSame('invited', $secondUser->tenantMemberships()->firstOrFail()->status);
    }

    public function test_membership_uniqueness_is_scoped_to_tenant(): void
    {
        $user = User::factory()->create();
        $firstTenant = Tenant::query()->create([
            'name' => 'Tenant One',
            'slug' => 'tenant-one',
        ]);
        $secondTenant = Tenant::query()->create([
            'name' => 'Tenant Two',
            'slug' => 'tenant-two',
        ]);

        $firstTenant->memberships()->create(['user_id' => $user->id, 'status' => 'active']);
        $secondTenant->memberships()->create(['user_id' => $user->id, 'status' => 'active']);

        $this->assertSame(2, TenantMembership::query()->where('user_id', $user->id)->count());
    }
}
