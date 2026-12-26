<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DocumentNumberSequence;
use App\Models\FinancialPeriod;
use App\Models\IssuedDocumentNumber;
use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\TaxCode;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SystemConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SystemConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tax_codes_and_branch_settings_are_tenant_and_branch_isolated(): void
    {
        [$tenant, $company, $owner, $branch, $otherBranch] = $this->fixture();
        $tax = TaxCode::query()->create([
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
            'code' => 'VAT10',
            'name' => 'Configured VAT',
            'rate' => '10',
            'calculation_method' => 'exclusive',
            'is_active' => true,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        $this->assertDatabaseHas('tax_codes', ['id' => $tax->id, 'tenant_id' => $tenant->id, 'company_id' => $company->id]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id, 'active_branch_id' => $branch->id])
            ->put(route('system-settings.pos.update'), [
                'receipt_format' => 'thermal-80',
                'payment_methods' => ['Cash', 'Card'],
                'cash_rounding' => 'nearest',
                'barcode_input' => 'scanner',
                'default_selling_mode' => 'retail',
            ])
            ->assertRedirect();

        $service = app(SystemConfigurationService::class);
        $this->assertSame('scanner', $service->setting($tenant, $company, $branch, 'pos', 'pos')['barcode_input']);
        $this->assertNull($service->setting($tenant, $company, $otherBranch, 'pos', 'pos'));
    }

    public function test_permission_restriction_and_financial_period_lock_are_enforced(): void
    {
        [$tenant, $company, $owner, $branch] = $this->fixture();
        $user = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $user->id, 'status' => 'active']);

        $this->actingAs($user)->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('system-settings.index'))
            ->assertForbidden();

        $period = FinancialPeriod::query()->create([
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
            'period_code' => 'FY26',
            'starts_at' => '2026-01-01',
            'ends_at' => '2026-12-31',
        ]);
        $this->actingAs($owner)->withSession(['active_tenant_id' => $tenant->id])
            ->post(route('system-settings.periods.lock', $period))
            ->assertRedirect();
        $this->assertNotNull($period->fresh()->locked_at);
    }

    public function test_preview_does_not_consume_and_allocations_are_unique_and_historical(): void
    {
        [$tenant, $company, $owner, $branch] = $this->fixture();
        $sequence = DocumentNumberSequence::query()->create([
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'document_type' => 'tax_invoice',
            'prefix' => 'INV',
            'use_financial_year' => true,
            'padding' => 5,
            'reset_policy' => 'never',
            'period_key' => 'never',
            'last_number' => 0,
            'separator' => '-',
        ]);

        $service = app(SystemConfigurationService::class);
        $preview = $service->previewDocumentNumber($sequence);
        $this->assertSame(0, (int) $sequence->fresh()->last_number);
        $this->assertSame(0, IssuedDocumentNumber::query()->count());

        $first = $service->allocateDocumentNumber($sequence);
        $second = $service->allocateDocumentNumber($sequence);
        $this->assertNotSame($first, $second);
        $this->assertSame(2, IssuedDocumentNumber::query()->where('document_type', 'tax_invoice')->count());
        $this->assertDatabaseHas('issued_document_numbers', ['tenant_id' => $tenant->id, 'company_id' => $company->id, 'document_number' => $first]);
    }

    private function fixture(): array
    {
        $tenant = Tenant::query()->create(['name' => 'Configuration Tenant', 'slug' => 'configuration-tenant']);
        $owner = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $owner->id, 'status' => 'active']);

        $module = PermissionModule::query()->create([
            'scope' => 'tenant',
            'code' => 'configuration-test',
            'name' => 'Configuration Test',
        ]);
        $codes = [
            'system_settings.view',
            'system_settings.manage',
            'system_settings.tax.manage',
            'system_settings.numbering.manage',
            'system_settings.documents.manage',
            'system_settings.security.manage',
        ];
        $role = $tenant->roles()->create([
            'name' => 'Configuration Owner',
            'code' => 'configuration-owner',
            'is_owner_role' => true,
            'is_protected' => true,
            'is_system' => true,
        ]);
        foreach ($codes as $code) {
            $permission = Permission::query()->firstOrCreate(
                ['scope' => 'tenant', 'code' => $code],
                ['permission_module_id' => $module->id, 'name' => $code, 'action' => 'manage'],
            );
            $role->permissions()->attach($permission->id);
        }
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'role_id' => $role->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $company = Company::query()->create([
            'company_code' => 'CFG-01',
            'name' => 'Configuration Company',
            'currency_code' => 'USD',
            'is_active' => true,
        ]);
        $company->tenant()->associate($tenant)->save();
        $branch = $company->branches()->create([
            'branch_code' => 'CFG-B1',
            'branch_name' => 'Configuration Shop 01',
            'branch_type' => 'retail_shop',
            'is_active' => true,
        ]);
        $otherBranch = $company->branches()->create([
            'branch_code' => 'CFG-B2',
            'branch_name' => 'Configuration Shop 02',
            'branch_type' => 'retail_shop',
            'is_active' => true,
        ]);

        return [$tenant, $company, $owner, $branch, $otherBranch];
    }
}
