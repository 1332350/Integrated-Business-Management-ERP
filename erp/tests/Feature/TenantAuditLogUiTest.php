<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantAuditLogUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_log_page_filters_events_and_never_shows_another_tenants_entries(): void
    {
        [$tenant, $user] = $this->auditAdministrator();
        $otherTenant = Tenant::query()->create([
            'name' => 'Other Audit Tenant',
            'slug' => 'other-audit-tenant',
        ]);
        AuditLog::query()->create([
            'tenant_id' => $tenant->id,
            'action' => 'user.created',
            'module' => 'users',
            'new_values' => ['name' => 'First member'],
            'occurred_at' => now()->subMinute(),
        ]);
        AuditLog::query()->create([
            'tenant_id' => $tenant->id,
            'action' => 'role.created',
            'module' => 'roles',
            'new_values' => ['name' => 'Branch Reader'],
            'occurred_at' => now(),
        ]);
        AuditLog::query()->create([
            'tenant_id' => $otherTenant->id,
            'action' => 'tenant.secret',
            'module' => 'users',
            'new_values' => ['name' => 'Other customer secret'],
            'occurred_at' => now(),
        ]);

        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('First member')
            ->assertSee('Branch Reader')
            ->assertDontSee('Other customer secret');

        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('audit-logs.index', ['action' => 'role.created']))
            ->assertOk()
            ->assertSee('Branch Reader')
            ->assertDontSee('First member')
            ->assertDontSee('Other customer secret');
    }

    private function auditAdministrator(): array
    {
        $tenant = Tenant::query()->create([
            'name' => 'Audit Tenant',
            'slug' => 'audit-tenant',
        ]);
        $user = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $user->id, 'status' => 'active']);
        $module = PermissionModule::query()->create([
            'scope' => 'tenant',
            'code' => 'audit_logs',
            'name' => 'Audit Logs',
        ]);
        $permission = Permission::query()->create([
            'permission_module_id' => $module->id,
            'scope' => 'tenant',
            'code' => 'audit_logs.view',
            'name' => 'View',
            'action' => 'view',
        ]);
        $role = $tenant->roles()->create([
            'name' => 'Auditor',
            'code' => 'auditor-role',
        ]);
        $role->permissions()->attach($permission->id);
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
