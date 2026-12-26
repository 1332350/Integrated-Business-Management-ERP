<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Quotation;
use App\Models\QuotationConversionHistory;
use App\Models\QuotationItem;
use App\Models\SalesOrder;
use App\Models\TaxCode;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalesOrderModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_sales_order_creation_preserves_financial_snapshots(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $tax = TaxCode::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'code' => 'SO-VAT', 'name' => 'Sales VAT',
            'rate' => '10', 'calculation_method' => 'exclusive', 'is_active' => true, 'effective_from' => '2026-01-01',
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('sales-orders.store'), [
                'customer_id' => $customer->id, 'branch_id' => $branch->id, 'order_date' => '2026-12-25',
                'requested_delivery_date' => '2027-01-10', 'expected_delivery_date' => '2027-01-12', 'currency' => 'USD', 'exchange_rate' => '1',
                'subject' => 'Direct order', 'document_discount_type' => 'fixed', 'discount_amount' => '10',
                'items' => [['description' => 'Office Service', 'item_code' => 'SVC-1', 'unit' => 'unit', 'quantity' => '2', 'unit_price' => '100', 'discount_type' => 'percent', 'discount_value' => '10', 'tax_code_id' => $tax->id]],
            ])->assertRedirect();
        $order = SalesOrder::query()->firstOrFail();
        $this->assertSame('direct', $order->source_type);
        $this->assertStringStartsWith('SO-', $order->sales_order_number);
        $this->assertSame('188.0000', (string) $order->grand_total);
        $this->assertDatabaseHas('sales_order_items', ['sales_order_id' => $order->id, 'tax_rate_snapshot' => '10.0000', 'tax_method_snapshot' => 'exclusive']);
        $tax->update(['rate' => '25']);
        $this->assertSame('10.0000', (string) $order->items()->firstOrFail()->tax_rate_snapshot);
    }

    public function test_accepted_quotation_conversion_is_duplicate_safe_and_preserves_snapshot(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $quotation = Quotation::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'quotation_number' => 'QUO-CONVERT-001', 'quotation_date' => '2026-12-25', 'valid_until' => '2027-01-24',
            'currency' => 'USD', 'exchange_rate' => '1', 'issued_subtotal' => '100', 'issued_tax_total' => '10', 'issued_grand_total' => '110',
            'subtotal' => '100', 'tax_total' => '10', 'grand_total' => '110', 'status' => 'accepted', 'revision_number' => 1, 'created_by' => $owner->id,
            'customer_snapshot' => ['name' => $customer->name], 'company_snapshot' => ['name' => $company->name], 'branch_snapshot' => ['branch_name' => $branch->branch_name],
        ]);
        QuotationItem::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'quotation_id' => $quotation->id, 'item_code' => 'Q-1', 'description' => 'Quoted item', 'unit' => 'unit',
            'quantity' => '1', 'unit_price' => '100', 'discount_type' => 'fixed', 'discount_value' => '0', 'discount_amount' => '0', 'tax_rate_snapshot' => '10', 'tax_method_snapshot' => 'exclusive',
            'tax_amount' => '10', 'line_subtotal' => '100', 'line_total' => '110', 'display_order' => 0,
        ]);
        $history = QuotationConversionHistory::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'quotation_id' => $quotation->id, 'target_module' => 'sales_order', 'converted_by' => $owner->id, 'status' => 'prepared',
            'snapshot' => ['quotation_number' => $quotation->quotation_number, 'customer_id' => $customer->id, 'grand_total' => '110'],
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('sales-orders.convert', $quotation))->assertRedirect();
        $order = SalesOrder::query()->firstOrFail();
        $this->assertSame($quotation->id, $order->source_quotation_id);
        $this->assertSame('110.0000', (string) $order->grand_total);
        $this->assertDatabaseHas('quotation_conversion_histories', ['id' => $history->id, 'target_id' => $order->id, 'status' => 'converted']);
        $this->post(route('sales-orders.convert', $quotation))->assertRedirect();
        $this->assertSame(1, SalesOrder::query()->where('source_quotation_id', $quotation->id)->count());
    }

    public function test_lifecycle_approval_confirmation_cancellation_and_cross_branch_security(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $otherBranch = $company->branches()->create(['tenant_id' => $tenant->id, 'branch_code' => 'SO-B2', 'branch_name' => 'Other Shop', 'branch_type' => 'retail_shop', 'is_active' => true]);
        $order = SalesOrder::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'sales_order_number' => 'SO-LIFE-001', 'order_date' => '2026-12-25', 'currency' => 'USD', 'exchange_rate' => '1', 'grand_total' => '100', 'status' => 'draft', 'revision_number' => 1, 'created_by' => $owner->id,
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('sales-orders.submit', $order))->assertRedirect();
        $status = $order->fresh()->status;
        if ($status === 'pending_approval') {
            $this->post(route('sales-orders.approve', $order))->assertRedirect();
        }
        $this->post(route('sales-orders.confirm', $order))->assertRedirect();
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $otherBranch->id])
            ->get(route('sales-orders.show', $order))->assertNotFound();
        $this->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('sales-orders.cancel', $order), ['reason' => 'Customer cancelled'])->assertRedirect();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertDatabaseHas('sales_orders', ['id' => $order->id, 'cancellation_reason' => 'Customer cancelled']);
    }

    public function test_rejected_quotation_cannot_be_converted_and_branch_null_is_hidden(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $rejected = Quotation::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'quotation_number' => 'QUO-REJECTED', 'quotation_date' => '2026-12-25', 'valid_until' => '2027-01-24', 'currency' => 'USD', 'status' => 'rejected', 'revision_number' => 1,
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('sales-orders.convert', $rejected))->assertStatus(422);
        $nullCustomer = Customer::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => null, 'customer_code' => 'SO-NULL', 'customer_type' => 'individual', 'name' => 'Null Customer', 'status' => 'active', 'credit_limit' => 0,
        ]);
        $nullOrder = SalesOrder::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => null, 'customer_id' => $nullCustomer->id, 'sales_order_number' => 'SO-NULL-001', 'order_date' => '2026-12-25', 'currency' => 'USD', 'status' => 'draft', 'revision_number' => 1,
        ]);
        $this->get(route('sales-orders.show', $nullOrder))->assertNotFound();
    }

    private function fixture(): array
    {
        $tenant = Tenant::query()->create(['name' => 'Sales Order Tenant', 'slug' => 'sales-order-tenant']);
        $owner = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $owner->id, 'status' => 'active']);
        $module = PermissionModule::query()->create(['scope' => 'tenant', 'code' => 'sales-order-test', 'name' => 'Sales Order Test']);
        $codes = ['sales_orders.view', 'sales_orders.create', 'sales_orders.update', 'sales_orders.delete', 'sales_orders.approve', 'sales_orders.confirm', 'sales_orders.cancel', 'sales_orders.close', 'sales_orders.amend', 'sales_orders.print', 'sales_orders.export', 'sales_orders.view_reports', 'sales_orders.convert_quotation'];
        $role = $tenant->roles()->create(['name' => 'Sales Order Owner', 'code' => 'sales-order-owner', 'is_owner_role' => true, 'is_protected' => true, 'is_system' => true, 'is_active' => true]);
        foreach ($codes as $code) {
            $permission = Permission::query()->firstOrCreate(['scope' => 'tenant', 'code' => $code], ['permission_module_id' => $module->id, 'name' => $code, 'action' => 'manage']);
            $role->permissions()->attach($permission->id);
        }
        DB::table('user_roles')->insert(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        $company = Company::query()->create(['company_code' => 'SO-01', 'name' => 'Sales Order Company', 'currency_code' => 'USD', 'is_active' => true]);
        $company->tenant()->associate($tenant)->save();
        $branch = $company->branches()->create(['tenant_id' => $tenant->id, 'branch_code' => 'SO-B1', 'branch_name' => 'Sales Shop', 'branch_type' => 'retail_shop', 'is_active' => true]);
        $customer = Customer::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_code' => 'SO-C1', 'customer_type' => 'individual', 'name' => 'Sales Customer', 'status' => 'active', 'credit_limit' => 0]);
        DB::table('user_access_policies')->insert(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'all_branches' => true, 'all_branches_read_only' => false, 'all_warehouses' => false, 'all_warehouses_read_only' => true, 'created_at' => now(), 'updated_at' => now()]);

        return [$tenant, $company, $owner, $branch, $customer];
    }
}
