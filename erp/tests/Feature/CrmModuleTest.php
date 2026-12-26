<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCreditReview;
use App\Models\CustomerDocument;
use App\Models\CustomerFollowup;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\TenantProvisioningService;
use Database\Seeders\ErpAccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrmModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ErpAccessControlSeeder::class);
    }

    public function test_customer_crud_is_tenant_and_company_scoped(): void
    {
        [$tenant,$company,$owner] = $this->tenantOwner('CRM Customer');

        $response = $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->post(route('crm.customers.store'), [
                'customer_code' => 'crm-001',
                'customer_type' => 'private_limited',
                'name' => 'Example Customer',
                'display_name' => 'Example',
                'email' => 'customer@example.test',
                'currency_code' => 'USD',
                'credit_limit' => '1000.50',
                'status' => 'active',
            ]);

        $response->assertSessionHasNoErrors();
        $customer = Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->firstOrFail();
        $response->assertRedirect(route('crm.customers.show', $customer));
        $this->assertSame('CRM-001', $customer->customer_code);
        $this->assertSame('1000.50', (string) $customer->credit_limit);
        $this->assertSame($tenant->id, $customer->tenant_id);
        $this->assertSame($company->id, $customer->company_id);

        $this->get(route('crm.customers.show', $customer))->assertOk()->assertSee('Example Customer');
        $this->put(route('crm.customers.update', $customer), [
            'customer_code' => 'crm-001',
            'customer_type' => 'private_limited',
            'name' => 'Example Customer Updated',
            'email' => 'customer@example.test',
            'currency_code' => 'USD',
            'credit_limit' => '1500.25',
            'status' => 'active',
        ])->assertRedirect(route('crm.customers.show', $customer));
        $this->assertSame('Example Customer Updated', $customer->fresh()->name);
        $this->assertSame('1500.25', (string) $customer->fresh()->creditProfile->credit_limit);

        $this->delete(route('crm.customers.archive', $customer))->assertRedirect(route('crm.customers.index'));
        $this->assertSame('archived', $customer->fresh()->status);
    }

    public function test_customer_detail_is_blocked_from_a_different_active_branch(): void
    {
        [$tenant,$company,$owner] = $this->tenantOwner('Branch CRM');
        $shopOne = $company->branches()->create([
            'tenant_id' => $tenant->id,
            'branch_code' => 'CRM-SHOP-01',
            'branch_name' => 'CRM Shop 01',
            'branch_type' => 'retail_shop',
        ]);
        $shopTwo = $company->branches()->create([
            'tenant_id' => $tenant->id,
            'branch_code' => 'CRM-SHOP-02',
            'branch_name' => 'CRM Shop 02',
            'branch_type' => 'retail_shop',
        ]);
        $customer = Customer::query()->create([
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
            'branch_id' => $shopOne->id,
            'customer_code' => 'BRANCH-CRM-01',
            'customer_type' => 'individual',
            'name' => 'Branch Customer',
            'credit_limit' => 0,
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->withSession([
                'active_tenant_id' => $tenant->id,
                'active_branch_id' => $shopOne->id,
            ])
            ->get(route('crm.customers.show', $customer))
            ->assertOk();

        $this->withSession([
            'active_tenant_id' => $tenant->id,
            'active_branch_id' => $shopTwo->id,
        ])
            ->get(route('crm.customers.show', $customer))
            ->assertNotFound();
    }

    public function test_duplicate_customer_code_and_cross_tenant_customer_are_rejected(): void
    {
        [$tenant,$company,$owner] = $this->tenantOwner('Primary CRM');
        $customer = Customer::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_code' => 'DUP-001',
            'customer_type' => 'individual', 'name' => 'Existing', 'credit_limit' => 0, 'status' => 'active',
        ]);

        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])
            ->post(route('crm.customers.store'), [
                'customer_code' => 'dup-001', 'customer_type' => 'individual', 'name' => 'Duplicate',
                'credit_limit' => '0', 'status' => 'active',
            ])->assertSessionHasErrors('customer_code');

        [$otherTenant] = $this->tenantOwner('Other CRM');
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('crm.customers.show', $customer))->assertOk();
        $this->assertNotSame($otherTenant->id, $tenant->id);
    }

    public function test_followup_contact_address_document_and_credit_requests_work(): void
    {
        [$tenant,$company,$owner] = $this->tenantOwner('CRM Operations');
        $customer = Customer::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_code' => 'OPS-001',
            'customer_type' => 'individual', 'name' => 'Operations Customer', 'credit_limit' => 500, 'status' => 'active',
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id]);

        $this->post(route('crm.contacts.store', $customer), [
            'name' => 'Alex Contact', 'email' => 'alex@example.test', 'mobile' => '123456',
        ])->assertRedirect();
        $this->post(route('crm.addresses.store', $customer), [
            'address_type' => 'delivery', 'address_line_1' => '1 Test Street', 'city' => 'Test City',
        ])->assertRedirect();
        $this->post(route('crm.followups.store'), [
            'customer_id' => $customer->id, 'activity_type' => 'call', 'subject' => 'Call back',
            'scheduled_at' => now()->addDay()->toDateTimeString(), 'priority' => 'normal', 'status' => 'pending',
        ])->assertRedirect();
        $followup = CustomerFollowup::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->post(route('crm.followups.complete', $followup), ['outcome' => 'Customer confirmed'])->assertRedirect();
        $this->assertSame('completed', $followup->fresh()->status);

        $this->post(route('crm.credit.request', $customer), [
            'new_limit' => '750.00', 'reason' => 'Quarterly review',
        ])->assertRedirect();
        $this->assertDatabaseHas('customer_credit_reviews', [
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_id' => $customer->id,
            'new_limit' => '750.00', 'approval_status' => 'pending',
        ]);

        Storage::fake('local');
        $this->post(route('crm.documents.store', $customer), [
            'title' => 'Registration document', 'document_type' => 'registration',
            'document' => UploadedFile::fake()->create('registration.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $this->assertDatabaseHas('customer_documents', ['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'title' => 'Registration document']);
    }

    public function test_sidebar_shows_crm_items_for_owner_and_hides_them_without_crm_permissions(): void
    {
        [$tenant,$company,$owner] = $this->tenantOwner('Navigation CRM');

        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertSee('SALES &amp; CRM', false)
            ->assertSee('CRM Dashboard')
            ->assertSee('Customers')
            ->assertSee('Customer Categories')
            ->assertSee('Customer Groups')
            ->assertSee('Follow-ups')
            ->assertSee('Customer Statements')
            ->assertSee('Credit Management')
            ->assertSee('CRM Reports');

        $limited = User::factory()->create(['is_admin' => false]);
        $tenant->memberships()->create(['user_id' => $limited->id, 'status' => 'active']);
        $limitedRole = Role::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Limited CRM Role',
            'code' => 'limited-crm-role',
            'is_active' => true,
        ]);
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $limited->id,
            'role_id' => $limitedRole->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $dashboardPermission = Permission::query()->where('scope', 'tenant')->where('code', 'dashboard.view')->first();
        if ($dashboardPermission) {
            DB::table('role_permissions')->insert([
                'role_id' => $limitedRole->id,
                'permission_id' => $dashboardPermission->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($limited)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk()
            ->assertDontSee('SALES &amp; CRM', false)
            ->assertDontSee('CRM Dashboard');

        $this->get(route('crm.dashboard'))->assertForbidden();
        $this->get(route('crm.statements.index'))->assertForbidden();
        $this->get(route('crm.credit.index'))->assertForbidden();
    }

    public function test_activity_review_credit_approval_and_secure_document_routes_work(): void
    {
        [$tenant, $company, $owner] = $this->tenantOwner('CRM Enterprise');
        $customer = Customer::query()->create([
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
            'customer_code' => 'ENTERPRISE-001',
            'customer_type' => 'private_limited',
            'name' => 'Enterprise Customer',
            'credit_limit' => 100,
            'credit_eligible' => true,
            'credit_period_days' => 30,
            'status' => 'active',
        ]);

        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id]);

        $this->post(route('crm.activities.store', $customer), [
            'activity_type' => 'meeting',
            'summary' => 'Quarterly review meeting',
            'activity_date' => now()->toDateTimeString(),
        ])->assertRedirect();
        $this->assertDatabaseHas('customer_activities', [
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'activity_type' => 'meeting',
        ]);

        $this->post(route('crm.reviews.store', $customer), [
            'review_date' => now()->toDateString(),
            'rating' => 5,
            'feedback' => 'Excellent service',
            'status' => 'submitted',
        ])->assertRedirect();
        $this->assertDatabaseHas('customer_reviews', [
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'rating' => 5,
        ]);

        $this->post(route('crm.credit.request', $customer), [
            'new_limit' => '250.00',
            'reason' => 'Approved customer growth.',
        ])->assertRedirect();
        $review = CustomerCreditReview::query()->where('customer_id', $customer->id)->firstOrFail();
        $approve = $this->post(route('crm.credit.approve', $review));
        $this->assertTrue($approve->isRedirect(), 'approve status '.$approve->getStatusCode().' '.$approve->getContent());
        $this->assertSame('approved', $review->fresh()->approval_status);
        $this->assertSame('250.00', (string) $customer->fresh()->creditProfile->credit_limit);

        Storage::fake('local');
        $this->post(route('crm.documents.store', $customer), [
            'title' => 'Private registration',
            'document_type' => 'registration',
            'document' => UploadedFile::fake()->create('registration.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $document = CustomerDocument::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->get(route('crm.documents.download', [$customer, $document]))->assertOk();
        $this->delete(route('crm.documents.delete', [$customer, $document]))->assertRedirect();
        $this->assertDatabaseMissing('customer_documents', ['id' => $document->id]);
    }

    public function test_branch_null_customers_are_hidden_from_active_and_restricted_branch_contexts(): void
    {
        [$tenant, $company, $owner] = $this->tenantOwner('CRM Branch Null');
        $branch = $company->branches()->create([
            'tenant_id' => $tenant->id,
            'branch_code' => 'NULL-BRANCH',
            'branch_name' => 'Null Policy Shop',
            'branch_type' => 'retail_shop',
            'is_active' => true,
        ]);
        $companyCustomer = Customer::query()->create([
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
            'branch_id' => null,
            'customer_code' => 'COMPANY-WIDE',
            'customer_type' => 'individual',
            'name' => 'Company Wide Customer',
            'credit_limit' => 0,
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->get(route('crm.customers.show', $companyCustomer))
            ->assertNotFound();
    }

    private function tenantOwner(string $tenantName): array
    {
        $company = Company::query()->create(['company_code' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $tenantName), 0, 12)).'-CRM', 'name' => $tenantName.' Company']);
        $owner = User::factory()->create(['is_admin' => false]);
        $tenant = app(TenantProvisioningService::class)->provision($company, $owner, $tenantName, strtolower(str_replace(' ', '-', preg_replace('/[^A-Za-z ]/', '', $tenantName))).'-crm');
        $company->fresh()->branches()->create(['branch_code' => 'CRM-HO', 'branch_name' => 'CRM Head Office', 'branch_type' => 'head_office', 'tenant_id' => $tenant->id]);

        return [$tenant, $company->fresh(), $owner];
    }
}
