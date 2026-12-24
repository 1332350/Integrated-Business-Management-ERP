<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserSessionManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_revoked_session_is_denied_on_its_next_request(): void
    {
        [$tenant, $user] = $this->tenantUser();

        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('tenant.dashboard'))
            ->assertOk();

        $sessionHash = hash('sha256', app('session')->driver()->getId());
        $this->assertDatabaseHas('user_sessions', [
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'session_hash' => $sessionHash,
        ]);

        DB::table('user_sessions')->where('session_hash', $sessionHash)->update(['revoked_at' => now()]);

        $sessionStore = app('session')->driver();
        $sessionStore->setId('revoked-session-test');
        $sessionStore->start();
        $request = Request::create('/workspace');
        $request->setLaravelSession($sessionStore);
        $request->setUserResolver(fn () => $user);
        Auth::login($user);
        $revokedHash = hash('sha256', $request->session()->getId());
        DB::table('user_sessions')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'session_hash' => $revokedHash,
            'revoked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = app(\App\Http\Middleware\TrackUserSession::class)->handle(
            $request,
            fn () => response('Revoked session should not continue.'),
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('login'), $response->headers->get('Location'));
    }

    public function test_session_revoke_management_is_tenant_scoped_and_audited(): void
    {
        [$tenant, $owner, $target] = $this->tenantUser(withUserManagement: true);
        $session = $target->sessions()->create([
            'tenant_id' => $tenant->id,
            'session_hash' => hash('sha256', 'private-session-id'),
            'ip_address' => '192.0.2.1',
            'last_seen_at' => now(),
        ]);
        $otherTenant = Tenant::query()->create([
            'name' => 'Other Tenant',
            'slug' => 'sessions-other-tenant',
        ]);
        $otherTenant->memberships()->create(['user_id' => $owner->id, 'status' => 'active']);
        $otherTenant->memberships()->create(['user_id' => $target->id, 'status' => 'active']);
        $otherRole = $otherTenant->roles()->create([
            'name' => 'Other Tenant Session Administrator',
            'code' => 'other-session-administrator',
        ]);
        $otherRole->permissions()->attach(Permission::query()
            ->where('scope', 'tenant')
            ->whereIn('code', ['users.view_activity', 'users.sessions.revoke'])
            ->pluck('id')
            ->all());
        DB::table('user_roles')->insert([
            'tenant_id' => $otherTenant->id,
            'user_id' => $owner->id,
            'role_id' => $otherRole->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('users.sessions.index', $target))
            ->assertOk()
            ->assertSee('Active sessions')
            ->assertSee('192.0.2.1');

        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $otherTenant->id])
            ->delete(route('users.sessions.revoke', [$target, $session]))
            ->assertNotFound();

        $this->actingAs($owner)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->delete(route('users.sessions.revoke', [$target, $session]), ['reason' => 'Suspicious device activity'])
            ->assertRedirect();

        $this->assertNotNull($session->fresh()->revoked_at);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'actor_user_id' => $owner->id,
            'target_user_id' => $target->id,
            'action' => 'user.session.revoked',
            'reason' => 'Suspicious device activity',
        ]);
        $this->assertDatabaseMissing('audit_logs', ['new_values->session_hash' => $session->session_hash]);
    }

    private function tenantUser(bool $withUserManagement = false): array
    {
        $tenant = Tenant::query()->create([
            'name' => 'Session Tenant',
            'slug' => 'session-tenant',
        ]);
        $owner = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $owner->id, 'status' => 'active']);
        $module = PermissionModule::query()->create([
            'scope' => 'tenant',
            'code' => 'test',
            'name' => 'Test',
        ]);
        $codes = ['dashboard.view'];
        if ($withUserManagement) {
            $codes = array_merge($codes, [
                'users.view_activity',
                'users.sessions.revoke',
            ]);
        }
        $role = $tenant->roles()->create([
            'name' => 'Session Administrator',
            'code' => 'session-administrator',
        ]);
        foreach ($codes as $code) {
            $permission = Permission::query()->create([
                'permission_module_id' => $module->id,
                'scope' => 'tenant',
                'code' => $code,
                'name' => $code,
                'action' => str($code)->afterLast('.')->toString(),
            ]);
            $role->permissions()->attach($permission->id);
        }
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'role_id' => $role->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (! $withUserManagement) {
            return [$tenant, $owner];
        }

        $target = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $target->id, 'status' => 'active']);

        return [$tenant, $owner, $target];
    }
}
