<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SystemSetting;
use App\Models\TaxCode;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_invoice_recalculates_tax_and_issued_snapshot_is_preserved(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $tax = TaxCode::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'code' => 'INV-VAT', 'name' => 'Invoice VAT', 'rate' => '10', 'calculation_method' => 'exclusive', 'is_active' => true, 'effective_from' => '2026-01-01']);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('invoices.store'), [
                'customer_id' => $customer->id, 'branch_id' => $branch->id, 'invoice_date' => '2026-12-25', 'due_date' => '2027-01-24', 'currency' => 'USD', 'exchange_rate' => '1', 'document_discount_type' => 'fixed', 'discount_amount' => '10',
                'items' => [['description' => 'Invoice item', 'item_code' => 'INV-1', 'unit' => 'unit', 'quantity' => '2', 'unit_price' => '100', 'discount_type' => 'percent', 'discount_value' => '10', 'tax_code_id' => $tax->id]],
            ])->assertRedirect();
        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame('188.0000', (string) $invoice->grand_total);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoice->id, 'tax_rate_snapshot' => '10.0000', 'tax_method_snapshot' => 'exclusive']);
        $tax->update(['rate' => '25']);
        $this->assertSame('10.0000', (string) $invoice->items()->firstOrFail()->tax_rate_snapshot);
    }

    public function test_confirmed_sales_order_partial_invoice_allocation_is_duplicate_safe(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $order = SalesOrder::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'sales_order_number' => 'SO-INV-001', 'order_date' => '2026-12-25', 'currency' => 'USD', 'exchange_rate' => '1', 'grand_total' => '110', 'issued_grand_total' => '110', 'status' => 'confirmed', 'revision_number' => 1, 'created_by' => $owner->id,
        ]);
        $line = SalesOrderItem::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'sales_order_id' => $order->id, 'item_code' => 'SO-1', 'description' => 'Partially invoiced item', 'unit' => 'unit', 'ordered_quantity' => '10', 'invoiced_quantity' => '0', 'unit_price' => '10', 'discount_type' => 'fixed', 'discount_value' => '0', 'discount_amount' => '0', 'tax_rate_snapshot' => '0', 'tax_method_snapshot' => 'exempt', 'tax_amount' => '0', 'line_subtotal' => '100', 'line_total' => '100', 'display_order' => 0,
        ]);
        $response = $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('invoices.convert', $order), ['allocations' => [['sales_order_item_id' => $line->id, 'quantity' => '4']]]);
        $this->assertTrue($response->isRedirect(), 'Convert status '.$response->getStatusCode().' '.$response->getContent());
        $response->assertSessionHasNoErrors();
        $invoice = Invoice::query()->firstOrFail();
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoice->id, 'sales_order_item_id' => $line->id, 'quantity' => '4.0000']);
        $this->assertSame('4.0000', (string) $line->fresh()->invoiced_quantity);
        $this->post(route('invoices.convert', $order), ['allocations' => [['sales_order_item_id' => $line->id, 'quantity' => '6']]])
            ->assertRedirect();
        $this->assertSame('10.0000', (string) $line->fresh()->invoiced_quantity);
    }

    public function test_multiple_partial_payment_and_reverse_updates_outstanding(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $invoice = Invoice::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id, 'invoice_number' => 'INV-PAY-001', 'invoice_date' => '2026-12-25', 'due_date' => '2027-01-24', 'currency' => 'USD', 'exchange_rate' => '1', 'grand_total' => '100', 'issued_grand_total' => '100', 'subtotal' => '100', 'tax_total' => '0', 'status' => 'issued', 'revision_number' => 1, 'created_by' => $owner->id,
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('payments.store'), [
                'customer_id' => $customer->id, 'branch_id' => $branch->id, 'payment_date' => '2026-12-25', 'method' => 'cash', 'amount' => '40', 'currency' => 'USD',
                'allocations' => [['invoice_id' => $invoice->id, 'amount' => '40']],
            ])->assertRedirect();
        $payment = CustomerPayment::query()->firstOrFail();
        $invoice = $invoice->fresh();
        $this->assertSame('partially_paid', $invoice->status);
        $this->post(route('payments.reverse', $payment), ['reason' => 'Duplicate payment'])->assertRedirect();
        $this->assertSame('reversed', $payment->fresh()->status);
        $this->assertDatabaseHas('customer_payments', ['id' => $payment->id, 'reversal_reason' => 'Duplicate payment']);
    }

    public function test_tenant_branch_and_overpayment_security_are_enforced(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $otherBranch = $company->branches()->create(['tenant_id' => $tenant->id, 'branch_code' => 'INV-B2', 'branch_name' => 'Other Invoice Shop', 'branch_type' => 'retail_shop', 'is_active' => true]);
        $invoice = Invoice::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id, 'invoice_number' => 'INV-SEC-001', 'invoice_date' => '2026-12-25', 'due_date' => '2027-01-24', 'currency' => 'USD', 'grand_total' => '50', 'issued_grand_total' => '50', 'status' => 'issued', 'revision_number' => 1,
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $otherBranch->id])
            ->get(route('invoices.show', $invoice))->assertNotFound();
        $this->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('payments.store'), [
                'customer_id' => $customer->id, 'branch_id' => $branch->id, 'payment_date' => '2026-12-25', 'method' => 'cash', 'amount' => '60', 'currency' => 'USD',
                'allocations' => [['invoice_id' => $invoice->id, 'amount' => '60']],
            ])->assertSessionHasErrors('allocations');
        $other = Tenant::query()->create(['name' => 'Other Invoice Tenant', 'slug' => 'other-invoice-tenant']);
        $otherCompany = Company::query()->create(['company_code' => 'INV-OTHER', 'name' => 'Other Invoice Company']);
        $otherCompany->tenant()->associate($other)->save();
        $otherInvoice = Invoice::query()->create(['tenant_id' => $other->id, 'company_id' => $otherCompany->id, 'customer_id' => Customer::query()->create(['tenant_id' => $other->id, 'company_id' => $otherCompany->id, 'customer_code' => 'INV-C-OTHER', 'customer_type' => 'individual', 'name' => 'Other', 'status' => 'active', 'credit_limit' => 0])->id, 'invoice_number' => 'INV-OTHER-001', 'invoice_date' => '2026-12-25', 'due_date' => '2027-01-24', 'currency' => 'USD', 'grand_total' => '10', 'status' => 'issued', 'revision_number' => 1]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])->get(route('invoices.show', $otherInvoice))->assertNotFound();
    }

    public function test_invoice_approval_and_separation_of_duties_are_enforced(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        SystemSetting::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'scope' => 'invoices', 'key' => 'approval',
            'value' => ['requires_approval' => true, 'approval_threshold' => 0, 'separation_of_duties' => true, 'authorized_approver_ids' => []],
        ]);
        $invoice = Invoice::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'invoice_number' => 'INV-APP-001', 'invoice_date' => '2026-12-25', 'due_date' => '2027-01-24', 'currency' => 'USD', 'grand_total' => '100', 'issued_grand_total' => '100', 'status' => 'draft', 'revision_number' => 1, 'created_by' => $owner->id,
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('invoices.submit', $invoice))->assertRedirect();
        $this->assertSame('pending_approval', $invoice->fresh()->status);
        $this->post(route('invoices.issue', $invoice))->assertStatus(422);
        $this->post(route('invoices.approve', $invoice))->assertStatus(422);
    }

    public function test_adjustment_lifecycle_draft_approval_post_and_credit_limit(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $invoice = Invoice::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'invoice_number' => 'INV-CN-001', 'invoice_date' => '2026-12-25', 'due_date' => '2027-01-24', 'currency' => 'USD', 'grand_total' => '100', 'issued_grand_total' => '100', 'total_credited' => '0', 'status' => 'issued', 'revision_number' => 1, 'created_by' => $owner->id,
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('invoices.adjustment', $invoice), ['adjustment_type' => 'credit_note', 'amount' => '25', 'reason' => 'Returned item'])->assertRedirect();
        $adjustment = InvoiceAdjustment::query()->firstOrFail();
        $this->assertSame('draft', $adjustment->status);
        $this->assertSame('0.0000', (string) $invoice->fresh()->total_credited);
        $this->post(route('invoices.adjustments.submit', $adjustment))->assertRedirect();
        $this->assertSame('pending_approval', $adjustment->fresh()->status);
        $approver = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $approver->id, 'status' => 'active']);
        $approverRole = $tenant->roles()->create(['name' => 'Invoice Approver', 'code' => 'invoice-approver', 'is_active' => true]);
        $permission = Permission::query()->where('scope', 'tenant')->where('code', 'invoices.approve_adjustment')->first();
        $approverRole->permissions()->attach($permission->id);
        DB::table('user_roles')->insert(['tenant_id' => $tenant->id, 'user_id' => $approver->id, 'role_id' => $approverRole->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_access_policies')->insert(['tenant_id' => $tenant->id, 'user_id' => $approver->id, 'all_branches' => true, 'all_branches_read_only' => false, 'all_warehouses' => false, 'all_warehouses_read_only' => true, 'created_at' => now(), 'updated_at' => now()]);
        $approve = $this->actingAs($approver)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])->post(route('invoices.adjustments.approve', $adjustment));
        $this->assertTrue($approve->isRedirect(), 'Approve status '.$approve->getStatusCode().' '.$approve->getContent());
        $post = $this->post(route('invoices.adjustments.post', $adjustment));
        $this->assertTrue($post->isRedirect(), 'Post status '.$post->getStatusCode().' '.$post->getContent());
        $this->assertSame('posted', $adjustment->fresh()->status);
        $this->assertSame('25.0000', (string) $invoice->fresh()->total_credited);
        $this->post(route('invoices.adjustments.post', $adjustment))->assertStatus(422);
    }

    public function test_multiple_invoice_payment_allocations_and_advance_reversal(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $first = Invoice::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id, 'invoice_number' => 'INV-MULTI-1', 'invoice_date' => '2026-12-25', 'due_date' => '2027-01-24', 'currency' => 'USD', 'grand_total' => '50', 'issued_grand_total' => '50', 'status' => 'issued', 'revision_number' => 1, 'created_by' => $owner->id]);
        $second = Invoice::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id, 'invoice_number' => 'INV-MULTI-2', 'invoice_date' => '2026-12-25', 'due_date' => '2027-01-24', 'currency' => 'USD', 'grand_total' => '50', 'issued_grand_total' => '50', 'status' => 'issued', 'revision_number' => 1, 'created_by' => $owner->id]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('payments.store'), [
                'customer_id' => $customer->id, 'branch_id' => $branch->id, 'payment_date' => '2026-12-25', 'method' => 'bank_transfer', 'amount' => '130', 'currency' => 'USD',
                'allocations' => [['invoice_id' => $first->id, 'amount' => '50'], ['invoice_id' => $second->id, 'amount' => '50']],
            ])->assertRedirect();
        $payment = CustomerPayment::query()->firstOrFail();
        $this->assertDatabaseHas('customer_payment_allocations', ['customer_payment_id' => $payment->id, 'allocation_type' => 'advance', 'amount' => '30.0000']);
        $this->post(route('payments.reverse', $payment), ['reason' => 'Bank reversal'])->assertRedirect();
        $this->assertSame('reversed', $payment->fresh()->status);
        $this->assertDatabaseMissing('customer_payment_allocations', ['customer_payment_id' => $payment->id]);
    }

    private function fixture(): array
    {
        $tenant = Tenant::query()->create(['name' => 'Invoice Tenant', 'slug' => 'invoice-tenant']);
        $owner = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $owner->id, 'status' => 'active']);
        $module = PermissionModule::query()->create(['scope' => 'tenant', 'code' => 'invoice-test', 'name' => 'Invoice Test']);
        $codes = ['invoices.view', 'invoices.approve', 'invoices.update', 'invoices.create', 'invoices.issue', 'invoices.cancel', 'invoices.print', 'invoices.view_reports', 'invoices.convert_sales_order', 'invoices.create_credit_note', 'invoices.create_debit_note', 'invoices.approve_adjustment', 'payments.view', 'payments.create', 'payments.reverse', 'payments.print_receipt', 'sales_orders.view'];
        $role = $tenant->roles()->create(['name' => 'Invoice Owner', 'code' => 'invoice-owner', 'is_owner_role' => true, 'is_protected' => true, 'is_system' => true, 'is_active' => true]);
        foreach ($codes as $code) {
            $permission = Permission::query()->firstOrCreate(['scope' => 'tenant', 'code' => $code], ['permission_module_id' => $module->id, 'name' => $code, 'action' => 'manage']);
            $role->permissions()->attach($permission->id);
        }
        DB::table('user_roles')->insert(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_access_policies')->insert(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'all_branches' => true, 'all_branches_read_only' => false, 'all_warehouses' => false, 'all_warehouses_read_only' => true, 'created_at' => now(), 'updated_at' => now()]);
        $company = Company::query()->create(['company_code' => 'INV-01', 'name' => 'Invoice Company', 'currency_code' => 'USD', 'is_active' => true]);
        $company->tenant()->associate($tenant)->save();
        $branch = $company->branches()->create(['tenant_id' => $tenant->id, 'branch_code' => 'INV-B1', 'branch_name' => 'Invoice Shop', 'branch_type' => 'retail_shop', 'is_active' => true]);
        $customer = Customer::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_code' => 'INV-C1', 'customer_type' => 'individual', 'name' => 'Invoice Customer', 'status' => 'active', 'credit_limit' => 0]);

        return [$tenant, $company, $owner, $branch, $customer];
    }
}
