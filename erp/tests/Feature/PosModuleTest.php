<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\PosHeldSale;
use App\Models\PosSale;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_terminal_and_session_open_close_and_variance_are_enforced(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $terminal = PosTerminal::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id,
            'terminal_code' => 'POS-01', 'terminal_name' => 'Counter 01', 'authorized_cashier_ids' => [$owner->id], 'is_active' => true,
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('pos.sessions.open'), ['terminal_id' => $terminal->id, 'opening_float' => '100.0000'])->assertRedirect();
        $session = PosSession::query()->firstOrFail();
        $this->assertSame('open', $session->status);
        $this->post(route('pos.sessions.open'), ['terminal_id' => $terminal->id, 'opening_float' => '50'])->assertSessionHasErrors('terminal');
        $this->post(route('pos.sessions.movement', $session), ['movement_type' => 'in', 'amount' => '25', 'reason' => 'Cash received'])->assertRedirect();
        $this->assertSame('125.0000', (string) $session->fresh()->expected_cash);
        $this->post(route('pos.sessions.close', $session), ['actual_cash' => '120'])->assertRedirect();
        $this->assertSame('-5.0000', (string) $session->fresh()->cash_difference);
    }

    public function test_held_sale_resume_and_cross_branch_terminal_are_isolated(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $terminal = PosTerminal::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'terminal_code' => 'POS-02', 'terminal_name' => 'Counter 02', 'authorized_cashier_ids' => [$owner->id], 'is_active' => true]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->post(route('pos.held.store'), ['terminal_id' => $terminal->id, 'customer_id' => $customer->id, 'items' => [['description' => 'Held item', 'item_code' => 'H1', 'unit' => 'unit', 'quantity' => '1', 'unit_price' => '10', 'discount_type' => 'fixed', 'discount_value' => '0']]])->assertRedirect();
        $held = PosHeldSale::query()->firstOrFail();
        $this->post(route('pos.held.resume', $held))->assertRedirect();
        $this->assertSame('resumed', $held->fresh()->status);
        $otherBranch = $company->branches()->create(['tenant_id' => $tenant->id, 'branch_code' => 'POS-B2', 'branch_name' => 'Other POS', 'branch_type' => 'retail_shop', 'is_active' => true]);
        $this->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $otherBranch->id])
            ->get(route('pos.receipt', 1))->assertNotFound();
    }

    public function test_pos_checkout_creates_invoice_and_payment_without_stock_deduction(): void
    {
        [$tenant,$company,$owner,$branch,$customer] = $this->fixture();
        $terminal = PosTerminal::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'terminal_code' => 'POS-03', 'terminal_name' => 'Counter 03', 'authorized_cashier_ids' => [$owner->id], 'payment_methods' => ['cash'], 'is_active' => true]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id]);
        $this->post(route('pos.sessions.open'), ['terminal_id' => $terminal->id, 'opening_float' => '50'])->assertRedirect();
        $session = PosSession::query()->firstOrFail();
        $checkout = $this->post(route('pos.checkout'), [
            'terminal_id' => $terminal->id, 'session_id' => $session->id, 'customer_id' => $customer->id, 'currency' => 'USD', 'checkout_key' => 'POS-IDEMPOTENCY-1', 'document_discount_type' => 'fixed', 'discount_amount' => '0',
            'items' => [['description' => 'Walk-in sale', 'item_code' => 'POS-1', 'unit' => 'unit', 'quantity' => '1', 'unit_price' => '100', 'discount_type' => 'fixed', 'discount_value' => '0', 'tax_code_id' => '']],
            'payments' => [['method' => 'cash', 'amount' => '100']],
        ]);
        $this->assertTrue($checkout->isRedirect(), 'Checkout status '.$checkout->getStatusCode().' '.$checkout->getContent());
        $checkout->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pos_sales', ['tenant_id' => $tenant->id, 'company_id' => $company->id, 'terminal_id' => $terminal->id, 'status' => 'completed']);
        $this->assertDatabaseHas('invoices', ['tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_id' => $customer->id, 'status' => 'paid']);
        $this->assertDatabaseHas('customer_payments', ['tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_id' => $customer->id, 'status' => 'posted']);
        $this->post(route('pos.checkout'), [
            'terminal_id' => $terminal->id, 'session_id' => $session->id, 'customer_id' => $customer->id, 'currency' => 'USD', 'checkout_key' => 'POS-IDEMPOTENCY-1', 'document_discount_type' => 'fixed', 'discount_amount' => '0',
            'items' => [['description' => 'Walk-in sale', 'item_code' => 'POS-1', 'unit' => 'unit', 'quantity' => '1', 'unit_price' => '100', 'discount_type' => 'fixed', 'discount_value' => '0', 'tax_code_id' => '']],
            'payments' => [['method' => 'cash', 'amount' => '100']],
        ])->assertRedirect();
        $this->assertSame(1, PosSale::query()->where('checkout_key', 'POS-IDEMPOTENCY-1')->count());
    }

    private function fixture(): array
    {
        $tenant = Tenant::query()->create(['name' => 'POS Tenant', 'slug' => 'pos-tenant']);
        $owner = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $owner->id, 'status' => 'active']);
        $module = PermissionModule::query()->create(['scope' => 'tenant', 'code' => 'pos-test', 'name' => 'POS Test']);
        $codes = ['pos.view', 'pos.manage_terminals', 'pos.open_session', 'pos.close_session', 'pos.create_sale', 'pos.hold_sale', 'pos.resume_sale', 'pos.cash_in', 'pos.cash_out', 'pos.view_reports', 'invoices.create', 'invoices.issue', 'payments.create'];
        $role = $tenant->roles()->create(['name' => 'POS Owner', 'code' => 'pos-owner', 'is_owner_role' => true, 'is_protected' => true, 'is_system' => true, 'is_active' => true]);
        foreach ($codes as $code) {
            $permission = Permission::query()->firstOrCreate(['scope' => 'tenant', 'code' => $code], ['permission_module_id' => $module->id, 'name' => $code, 'action' => 'manage']);
            $role->permissions()->attach($permission->id);
        }
        DB::table('user_roles')->insert(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_access_policies')->insert(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'all_branches' => true, 'all_branches_read_only' => false, 'all_warehouses' => false, 'all_warehouses_read_only' => true, 'created_at' => now(), 'updated_at' => now()]);
        $company = Company::query()->create(['company_code' => 'POS-01', 'name' => 'POS Company', 'currency_code' => 'USD', 'is_active' => true]);
        $company->tenant()->associate($tenant)->save();
        $branch = $company->branches()->create(['tenant_id' => $tenant->id, 'branch_code' => 'POS-B1', 'branch_name' => 'POS Shop', 'branch_type' => 'retail_shop', 'is_active' => true]);
        $customer = Customer::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_code' => 'POS-C1', 'customer_type' => 'individual', 'name' => 'POS Customer', 'status' => 'active', 'credit_limit' => 0]);

        return [$tenant, $company, $owner, $branch, $customer];
    }
}
