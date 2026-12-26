<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentNumberSequence;
use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Quotation;
use App\Models\QuotationConversionHistory;
use App\Models\SystemSetting;
use App\Models\TaxCode;
use App\Models\Tenant;
use App\Models\User;
use App\Services\QuotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QuotationModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_quotation_crud_tax_calculation_status_revision_and_conversion(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $tax = TaxCode::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'code' => 'VAT10', 'name' => 'VAT 10',
            'rate' => '10', 'calculation_method' => 'exclusive', 'is_active' => true, 'effective_from' => '2026-01-01',
        ]);
        DocumentNumberSequence::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id,
            'document_type' => 'quotation', 'prefix' => 'QUO', 'use_financial_year' => false, 'padding' => 5,
            'reset_policy' => 'never', 'period_key' => 'never', 'last_number' => 0, 'separator' => '-',
        ]);

        $payload = [
            'customer_id' => $customer->id, 'branch_id' => $branch->id, 'quotation_date' => '2026-12-25',
            'valid_until' => '2027-01-24', 'currency' => 'USD', 'exchange_rate' => '1', 'subject' => 'Test quotation',
            'document_discount_type' => 'fixed', 'discount_amount' => '10',
            'items' => [[
                'description' => 'Consulting', 'item_code' => 'SVC-01', 'unit' => 'hour', 'quantity' => '2',
                'unit_price' => '100', 'discount_type' => 'percent', 'discount_value' => '10', 'tax_code_id' => $tax->id,
            ]],
        ];
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('quotations.store'), $payload)->assertRedirect();
        $quotation = Quotation::query()->firstOrFail();
        $this->assertStringStartsWith('QUO-', $quotation->quotation_number);
        $this->assertSame('188.0000', (string) $quotation->grand_total);
        $this->assertDatabaseHas('quotation_items', ['quotation_id' => $quotation->id, 'tax_rate_snapshot' => '10.0000', 'tax_method_snapshot' => 'exclusive']);

        $payload['subject'] = 'Updated quotation';
        $this->put(route('quotations.update', $quotation), $payload)->assertRedirect();
        $this->post(route('quotations.submit', $quotation))->assertRedirect();

        $status = $quotation->fresh()->status;
        $this->assertContains($status, ['approved', 'pending_approval']);
        if ($status === 'approved') {
            $this->post(route('quotations.send', $quotation))->assertRedirect();
            $this->post(route('quotations.accept', $quotation))->assertRedirect();
        } else {
            $this->post(route('quotations.approve', $quotation))->assertRedirect();
            $this->post(route('quotations.send', $quotation))->assertRedirect();
            $this->post(route('quotations.accept', $quotation))->assertRedirect();
        }
        $accepted = $quotation->fresh();
        $this->assertSame('accepted', $accepted->status);
        $this->post(route('quotations.revise', $accepted))->assertRedirect();
        $revision = Quotation::query()->where('id', '!=', $accepted->id)->firstOrFail();
        $this->assertSame(2, $revision->revision_number);
        $this->post(route('quotations.convert', $accepted))->assertRedirect();
        $this->assertDatabaseHas('quotation_conversion_histories', ['tenant_id' => $tenant->id, 'quotation_id' => $accepted->id, 'target_module' => 'sales_order', 'status' => 'prepared']);
    }

    public function test_cross_tenant_and_branch_null_visibility_are_enforced(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $nullCustomer = Customer::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => null,
            'customer_code' => 'NULL-01', 'customer_type' => 'individual', 'name' => 'Branch Null Customer', 'status' => 'active', 'credit_limit' => 0,
        ]);
        $quotation = Quotation::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => null, 'customer_id' => $nullCustomer->id,
            'quotation_number' => 'QUO-CROSS-1', 'quotation_date' => '2026-12-25', 'valid_until' => '2027-01-24',
            'currency' => 'USD', 'exchange_rate' => '1', 'status' => 'draft', 'revision_number' => 1, 'created_by' => $owner->id,
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->get(route('quotations.show', $quotation))->assertNotFound();

        $other = Tenant::query()->create(['name' => 'Other Quote Tenant', 'slug' => 'other-quote-tenant']);
        $otherCompany = Company::query()->create(['company_code' => 'OTH-Q', 'name' => 'Other Company']);
        $otherCompany->tenant()->associate($other)->save();
        $otherBranch = $otherCompany->branches()->create(['branch_code' => 'OTH-B', 'branch_name' => 'Other Branch', 'branch_type' => 'retail_shop', 'is_active' => true]);
        $otherCustomer = $otherCompany ? Customer::query()->create(['tenant_id' => $other->id, 'company_id' => $otherCompany->id, 'branch_id' => $otherBranch->id, 'customer_code' => 'OTH-C', 'customer_type' => 'individual', 'name' => 'Other Customer', 'status' => 'active', 'credit_limit' => 0]) : null;
        $otherQuotation = Quotation::query()->create(['tenant_id' => $other->id, 'company_id' => $otherCompany->id, 'branch_id' => $otherBranch->id, 'customer_id' => $otherCustomer->id, 'quotation_number' => 'QUO-OTHER', 'quotation_date' => '2026-12-25', 'valid_until' => '2027-01-24', 'currency' => 'USD', 'status' => 'draft', 'revision_number' => 1]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('quotations.show', $otherQuotation))->assertNotFound();
    }

    public function test_approval_configuration_separation_and_rejection_reason_are_enforced(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $other = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $other->id, 'status' => 'active']);
        $role = $tenant->roles()->create(['name' => 'Approver', 'code' => 'quotation-approver', 'is_active' => true]);
        foreach (['quotations.approve', 'quotations.reject'] as $code) {
            $permission = Permission::query()->where('scope', 'tenant')->where('code', $code)->first();
            $role->permissions()->attach($permission->id);
        }
        DB::table('user_roles')->insert(['tenant_id' => $tenant->id, 'user_id' => $other->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_access_policies')->insert(['tenant_id' => $tenant->id, 'user_id' => $other->id, 'all_branches' => true, 'all_branches_read_only' => false, 'all_warehouses' => false, 'all_warehouses_read_only' => true, 'created_at' => now(), 'updated_at' => now()]);
        SystemSetting::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'scope' => 'quotations', 'key' => 'approval',
            'value' => ['requires_approval' => true, 'approval_threshold' => 0, 'separation_of_duties' => true, 'authorized_approver_ids' => [$owner->id, $other->id]],
        ]);
        $quotation = Quotation::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'quotation_number' => 'APPROVAL-001', 'quotation_date' => '2026-12-25', 'valid_until' => '2027-01-24', 'currency' => 'USD', 'exchange_rate' => '1', 'grand_total' => '100', 'status' => 'draft', 'revision_number' => 1, 'created_by' => $owner->id,
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])->post(route('quotations.submit', $quotation))->assertRedirect();
        $quotation = $quotation->fresh();
        $this->assertSame('pending_approval', $quotation->status);
        $this->actingAs($owner)->post(route('quotations.approve', $quotation))->assertStatus(422);
        $this->actingAs($other)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])->post(route('quotations.reject', $quotation), ['reason' => ''])->assertSessionHasErrors('reason');
        $rejection = $this->actingAs($other)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])->post(route('quotations.reject', $quotation), ['reason' => 'Commercial terms not acceptable']);
        $this->assertTrue($rejection->isRedirect(), 'Rejected response status '.$rejection->getStatusCode());
        $this->assertDatabaseHas('quotation_approvals', ['quotation_id' => $quotation->id, 'actor_id' => $other->id, 'action' => 'rejected', 'reason' => 'Commercial terms not acceptable']);
    }

    public function test_forbidden_status_transition_print_pdf_and_duplicate_conversion_are_blocked(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $quotation = Quotation::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'quotation_number' => 'STATE-001', 'quotation_date' => '2026-12-25', 'valid_until' => '2026-12-26', 'currency' => 'USD', 'grand_total' => '100', 'status' => 'draft', 'revision_number' => 1, 'created_by' => $owner->id,
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('quotations.accept', $quotation))->assertStatus(422);
        $this->put(route('quotations.update', $quotation), [
            'customer_id' => $customer->id, 'branch_id' => $branch->id, 'quotation_date' => '2026-12-25', 'valid_until' => '2027-01-24', 'currency' => 'USD', 'exchange_rate' => '1',
            'document_discount_type' => 'fixed', 'discount_amount' => '0', 'items' => [['description' => 'Item', 'unit' => 'unit', 'quantity' => '1', 'unit_price' => '100', 'discount_type' => 'fixed', 'discount_value' => '0', 'tax_code_id' => '']],
        ])->assertRedirect();
        $quotation->forceFill(['status' => 'accepted', 'issued_grand_total' => '100', 'issued_subtotal' => '100', 'issued_tax_total' => '0'])->save();
        $this->put(route('quotations.update', $quotation), [
            'customer_id' => $customer->id, 'branch_id' => $branch->id, 'quotation_date' => '2026-12-25', 'valid_until' => '2027-01-24', 'currency' => 'USD', 'exchange_rate' => '1',
            'document_discount_type' => 'fixed', 'discount_amount' => '0', 'items' => [['description' => 'Tampered', 'unit' => 'unit', 'quantity' => '1', 'unit_price' => '999', 'discount_type' => 'fixed', 'discount_value' => '0', 'tax_code_id' => '']],
        ])->assertStatus(422);
        $this->get(route('quotations.pdf', $quotation))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post(route('quotations.convert', $quotation))->assertRedirect();
        $this->post(route('quotations.convert', $quotation))->assertRedirect();
        $this->assertSame(1, QuotationConversionHistory::query()->where('quotation_id', $quotation->id)->count());
    }

    public function test_financial_calculation_handles_exclusive_inclusive_exempt_and_historical_tax_snapshots(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $exclusive = TaxCode::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'code' => 'EX10', 'name' => 'Exclusive', 'rate' => '10', 'calculation_method' => 'exclusive', 'is_active' => true, 'effective_from' => '2026-01-01']);
        $inclusive = TaxCode::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'code' => 'IN10', 'name' => 'Inclusive', 'rate' => '10', 'calculation_method' => 'inclusive', 'is_active' => true, 'effective_from' => '2026-01-01']);
        $service = app(QuotationService::class);
        $result = $service->calculate($tenant, $company, [
            ['description' => 'Exclusive', 'quantity' => '1', 'unit_price' => '100', 'discount_type' => 'fixed', 'discount_value' => '0', 'tax_code_id' => $exclusive->id, 'unit' => 'unit'],
            ['description' => 'Inclusive', 'quantity' => '1', 'unit_price' => '110', 'discount_type' => 'fixed', 'discount_value' => '0', 'tax_code_id' => $inclusive->id, 'unit' => 'unit'],
            ['description' => 'Exempt', 'quantity' => '1', 'unit_price' => '50', 'discount_type' => 'fixed', 'discount_value' => '0', 'tax_code_id' => '', 'unit' => 'unit'],
        ], 'fixed', '10');
        $this->assertSame('250', $result['subtotal']);
        $this->assertSame('20', $result['tax_total']);
        $this->assertSame('270', $result['grand_total']);
        $inclusive->update(['rate' => '20', 'calculation_method' => 'exclusive']);
        $this->assertDatabaseMissing('quotation_items', ['tax_rate_snapshot' => '20.0000']);
    }

    private function fixture(): array
    {
        $tenant = Tenant::query()->create(['name' => 'Quotation Tenant', 'slug' => 'quotation-tenant']);
        $owner = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $owner->id, 'status' => 'active']);
        $module = PermissionModule::query()->create(['scope' => 'tenant', 'code' => 'quotation-test', 'name' => 'Quotation Test']);
        $codes = ['quotations.view', 'quotations.create', 'quotations.update', 'quotations.delete', 'quotations.approve', 'quotations.send', 'quotations.accept', 'quotations.reject', 'quotations.cancel', 'quotations.revise', 'quotations.print', 'quotations.export', 'quotations.view_reports', 'sales.quotations.view'];
        $role = $tenant->roles()->create(['name' => 'Quotation Owner', 'code' => 'quotation-owner', 'is_owner_role' => true, 'is_protected' => true, 'is_system' => true, 'is_active' => true]);
        foreach ($codes as $code) {
            $permission = Permission::query()->firstOrCreate(['scope' => 'tenant', 'code' => $code], ['permission_module_id' => $module->id, 'name' => $code, 'action' => 'manage']);
            $role->permissions()->attach($permission->id);
        }
        DB::table('user_roles')->insert(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        $company = Company::query()->create(['company_code' => 'QTN-01', 'name' => 'Quotation Company', 'currency_code' => 'USD', 'is_active' => true]);
        $company->tenant()->associate($tenant)->save();
        $branch = $company->branches()->create(['tenant_id' => $tenant->id, 'branch_code' => 'QTN-B1', 'branch_name' => 'Quotation Shop', 'branch_type' => 'retail_shop', 'is_active' => true]);
        $customer = Customer::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_code' => 'QTN-C1', 'customer_type' => 'individual', 'name' => 'Quotation Customer', 'status' => 'active', 'credit_limit' => 0]);

        return [$tenant, $company, $owner, $branch, $customer];
    }
}
