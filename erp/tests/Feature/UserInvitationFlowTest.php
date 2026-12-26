<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserInvitation;
use App\Models\UserSecuritySetting;
use App\Models\Company;
use App\Models\Branch;
use App\Services\LoginAttemptService;
use App\Services\PermissionService;
use App\Services\UserInvitationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class UserInvitationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_free_invitation_applies_permissions_only_for_assigned_branch(): void
    {
        [$tenant, $administrator, $inviteeRole] = $this->userAdministrator();
        $company = $tenant->companies()->create([
            'company_code' => 'SHOP-ROLE-FREE',
            'name' => 'Role Free Company',
        ]);
        $shopOne = $company->branches()->create([
            'branch_code' => 'SHOP-01',
            'branch_name' => 'Shop 01',
            'branch_type' => 'retail_shop',
            'tenant_id' => $tenant->id,
        ]);
        $shopTwo = $company->branches()->create([
            'branch_code' => 'SHOP-02',
            'branch_name' => 'Shop 02',
            'branch_type' => 'retail_shop',
            'tenant_id' => $tenant->id,
        ]);
        $crmModule = PermissionModule::query()->firstOrCreate(
            ['scope' => 'tenant', 'code' => 'crm-test'],
            ['name' => 'CRM Test'],
        );
        $permission = Permission::query()->firstOrCreate(
            ['scope' => 'tenant', 'code' => 'crm.customers.view'],
            [
                'permission_module_id' => $crmModule->id,
                'name' => 'View Customers',
                'action' => 'view',
            ],
        );
        $administratorRoleId = DB::table('user_roles')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $administrator->id)
            ->value('role_id');
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $administratorRoleId,
            'permission_id' => $permission->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertNotNull($permission);

        $invitation = app(UserInvitationService::class)->invite($tenant, $administrator, [
            'email' => 'role-free@example.test',
            'first_name' => 'Role',
            'last_name' => 'Free',
            'role_ids' => [],
            'company_id' => $company->id,
            'branch_permissions' => [
                $shopOne->id => [$permission->id],
            ],
        ]);

        $this->assertDatabaseMissing('user_roles', [
            'tenant_id' => $tenant->id,
            'user_id' => $invitation->user_id,
        ]);

        $pending = DB::table('user_invitation_permission_assignments')
            ->where('invitation_id', $invitation->id)
            ->first();
        $this->assertNotNull($pending);
        $this->assertSame($shopOne->id, (int) $pending->branch_id);

        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $invitation->user_id,
            'company_id' => $company->id,
            'branch_id' => $shopOne->id,
            'access_level' => 'manage',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_access_policies')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $invitation->user_id,
            'all_branches' => false,
            'all_branches_read_only' => true,
            'default_branch_id' => $shopOne->id,
            'default_branch_company_id' => $company->id,
            'all_warehouses' => false,
            'all_warehouses_read_only' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plainToken = $invitation->plainTokenForCreation;
        $this->assertIsString($plainToken);
        $invitee = $invitation->user;

        app(UserInvitationService::class)->accept($plainToken, 'StrongPassword123');

        $this->assertDatabaseHas('user_branch_permission_assignments', [
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
            'user_id' => $invitee->id,
            'branch_id' => $shopOne->id,
            'permission_id' => $permission->id,
            'effect' => 'allow',
        ]);
        $this->assertDatabaseMissing('user_branch_permission_assignments', [
            'tenant_id' => $tenant->id,
            'branch_id' => $shopTwo->id,
            'permission_id' => $permission->id,
        ]);
        $this->assertTrue(app(PermissionService::class)->allowsForBranch(
            $invitee,
            $tenant,
            $shopOne->id,
            'crm.customers.view',
        ));
        $this->assertFalse(app(PermissionService::class)->allowsForBranch(
            $invitee,
            $tenant,
            $shopTwo->id,
            'crm.customers.view',
        ));
    }

    public function test_manual_invitation_link_requires_no_email_and_is_rejected_when_invalid_expired_revoked_or_reused(): void
    {
        [$tenant, $administrator, $inviteeRole] = $this->userAdministrator();
        Notification::fake();
        Queue::fake();

        $response = $this->actingAs($administrator)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->post(route('users.store'), [
                'first_name' => 'Manual',
                'last_name' => 'Invite',
                'email' => 'manual@example.test',
                'role_ids' => [$inviteeRole->id],
            ]);

        $response->assertRedirect(route('users.invitations.index'));
        $url = $response->getSession()->get('invitation_url');
        $this->assertIsString($url);
        $plainToken = basename(parse_url($url, PHP_URL_PATH));
        $this->assertSame(64, strlen($plainToken));
        $invitation = UserInvitation::query()->where('email', 'manual@example.test')->firstOrFail();
        $this->assertSame(hash('sha256', $plainToken), $invitation->token_hash);
        $this->assertDatabaseMissing('user_invitations', ['email' => 'manual@example.test', 'token_hash' => $plainToken]);
        Notification::assertNothingSent();
        Queue::assertNothingPushed();

        auth()->logout();
        $this->get(route('user-invitations.accept', str_repeat('a', 64)))
            ->assertNotFound();

        $this->get(route('user-invitations.accept', $plainToken))->assertOk();
        $this->post(route('user-invitations.accept.store', $plainToken), [
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
        ])->assertRedirect(route('tenant.dashboard'));
        $this->get(route('user-invitations.accept', $plainToken))->assertRedirect();
        auth()->logout();

        $expired = $this->createInvitationForStatusTest($tenant, $administrator, $inviteeRole, 'expired@example.test');
        $expired->forceFill(['expires_at' => now()->subMinute()])->save();
        $expiredToken = bin2hex(random_bytes(32));
        $expired->forceFill(['token_hash' => hash('sha256', $expiredToken)])->save();
        $this->get(route('user-invitations.accept', $expiredToken))->assertNotFound();

        $revoked = $this->createInvitationForStatusTest($tenant, $administrator, $inviteeRole, 'revoked@example.test');
        $revokedToken = bin2hex(random_bytes(32));
        $revoked->forceFill([
            'token_hash' => hash('sha256', $revokedToken),
            'revoked_at' => now(),
        ])->save();
        $this->get(route('user-invitations.accept', $revokedToken))->assertNotFound();
    }

    public function test_profile_is_created_through_user_relationship_with_user_id_primary_key(): void
    {
        $user = User::factory()->create();

        $profile = $user->profile()->create([
            'first_name' => 'Avery',
            'last_name' => 'Chen',
            'display_name' => 'Avery Chen',
            'mobile_number' => '+6500000000',
        ]);

        $this->assertSame($user->id, $profile->user_id);
        $this->assertSame($user->id, $profile->getKey());
        $this->assertFalse($profile->incrementing);
        $this->assertSame('user_id', $profile->getKeyName());
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'first_name' => 'Avery',
            'last_name' => 'Chen',
        ]);
        $this->assertSame('Avery Chen', $user->fresh()->profile->display_name);
    }

    public function test_tenant_admin_can_invite_user_and_invitee_can_accept_without_plaintext_token_storage(): void
    {
        [$tenant, $administrator, $inviteeRole] = $this->userAdministrator();
        $response = $this->actingAs($administrator)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->post(route('users.store'), [
                'first_name' => 'Avery',
                'last_name' => 'Chen',
                'display_name' => 'Avery Chen',
                'email' => 'avery@example.test',
                'employee_code' => 'EMP-204',
                'department' => 'Finance',
                'designation' => 'Analyst',
                'role_ids' => [$inviteeRole->id],
            ]);

        $response->assertRedirect(route('users.invitations.index'));
        $plainUrl = $response->getSession()->get('invitation_url');
        $this->assertIsString($plainUrl);
        $plainToken = basename(parse_url($plainUrl, PHP_URL_PATH));
        $this->assertSame(64, strlen($plainToken));
        $this->get(route('users.dashboard'))->assertOk()->assertSee('User management');
        $this->get(route('users.index'))->assertOk()->assertSee('avery@example.test');
        $this->get(route('users.invitations.index'))->assertOk()->assertSee('avery@example.test');

        $invitee = User::query()->where('email', 'avery@example.test')->firstOrFail();
        $invitation = UserInvitation::query()->where('tenant_id', $tenant->id)->where('user_id', $invitee->id)->firstOrFail();
        $this->assertSame('invited', $invitee->tenantMemberships()->where('tenant_id', $tenant->id)->value('status'));
        $this->assertSame('EMP-204', $invitee->tenantProfiles()->where('tenant_id', $tenant->id)->value('employee_code'));
        $this->assertNotSame('Avery123456789', $invitee->getRawOriginal('password'));
        $this->assertStringNotContainsString('token', json_encode($invitation->toArray()) ?: '');

        $this->assertSame(hash('sha256', $plainToken), $invitation->token_hash);

        auth()->logout();
        $this->get(route('user-invitations.accept', $plainToken))
            ->assertOk()
            ->assertSee('avery@example.test');
        $this->post(route('user-invitations.accept.store', $plainToken), [
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
        ])->assertRedirect(route('tenant.dashboard'));

        $this->assertTrue(Hash::check('StrongPassword123', $invitee->fresh()->password));
        $this->assertSame('active', $invitee->tenantMemberships()->where('tenant_id', $tenant->id)->value('status'));
        $this->assertDatabaseHas('user_roles', [
            'tenant_id' => $tenant->id,
            'user_id' => $invitee->id,
            'role_id' => $inviteeRole->id,
        ]);
        $this->assertNotNull($invitation->fresh()->accepted_at);
        $this->get(route('users.show', $invitee))->assertOk()->assertSee('Avery Chen');
        $this->get(route('users.login-history', $invitee))->assertOk();
        $this->get(route('users.activity', $invitee))->assertOk();

        $this->actingAs($administrator)->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('users.permission-overrides.edit', $invitee))
            ->assertOk()
            ->assertSee('Effective access exceptions')
            ->assertSee('users.view');
        $viewPermission = Permission::query()->where('scope', 'tenant')->where('code', 'users.view')->firstOrFail();
        $this->put(route('users.permission-overrides.update', $invitee), [
            'overrides' => [
                $viewPermission->id => ['effect' => 'deny', 'reason' => 'Remove unnecessary user directory access.'],
            ],
        ])->assertRedirect();
        $this->assertFalse(app(PermissionService::class)->allows($invitee, $tenant, 'users.view'));
        $this->assertDatabaseHas('user_permission_overrides', [
            'tenant_id' => $tenant->id,
            'user_id' => $invitee->id,
            'permission_id' => $viewPermission->id,
            'effect' => 'deny',
        ]);
    }

    public function test_invitation_cannot_assign_a_role_from_another_tenant(): void
    {
        [$tenant, $administrator, $inviteeRole] = $this->userAdministrator();
        $otherTenant = Tenant::query()->create(['name' => 'Other Workspace', 'slug' => 'other-workspace']);
        $otherRole = $otherTenant->roles()->create(['name' => 'Other Role', 'code' => 'other-role']);

        $this->actingAs($administrator)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->post(route('users.store'), [
                'first_name' => 'Casey',
                'last_name' => 'Cross',
                'email' => 'casey@example.test',
                'role_ids' => [$otherRole->id],
            ])
            ->assertSessionHasErrors('role_ids.0');

        $this->assertDatabaseMissing('tenant_memberships', [
            'tenant_id' => $tenant->id,
            'user_id' => User::query()->where('email', 'casey@example.test')->value('id'),
        ]);
    }

    public function test_repeated_failed_login_attempts_lock_the_account_and_record_history(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::query()->create(['name' => 'Lockout Workspace', 'slug' => 'lockout-workspace']);
        $tenant->memberships()->create(['user_id' => $user->id, 'status' => 'active']);
        $attempts = app(LoginAttemptService::class);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $attempts->failed($user, $user->email, 'invalid_credentials');
        }

        $this->assertSame(5, UserSecuritySetting::query()->where('user_id', $user->id)->value('failed_login_attempts'));
        $this->assertTrue($attempts->isLocked($user->fresh()));
        $this->assertDatabaseHas('user_login_histories', [
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'succeeded' => false,
            'event' => 'invalid_credentials',
        ]);
    }

    private function createInvitationForStatusTest(Tenant $tenant, User $administrator, Role $role, string $email): UserInvitation
    {
        return app(UserInvitationService::class)->invite($tenant, $administrator, [
            'email' => $email,
            'first_name' => 'Status',
            'last_name' => 'Test',
            'role_ids' => [$role->id],
        ]);
    }

    private function userAdministrator(): array
    {
        $tenant = Tenant::query()->create(['name' => 'Users Workspace', 'slug' => 'users-workspace']);
        $administrator = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $administrator->id, 'status' => 'active']);
        $module = PermissionModule::query()->create([
            'scope' => 'tenant',
            'code' => 'users',
            'name' => 'User Management',
        ]);
        $permissions = [];
        foreach ([
            'users.view',
            'users.create',
            'users.edit',
            'users.activate',
            'users.deactivate',
            'users.suspend',
            'users.reset_password',
            'users.assign_roles',
            'users.view_activity',
            'permission_overrides.view',
            'permission_overrides.manage',
        ] as $code) {
            $permissions[$code] = Permission::query()->create([
                'permission_module_id' => $module->id,
                'scope' => 'tenant',
                'code' => $code,
                'name' => $code,
                'action' => str($code)->afterLast('.')->toString(),
            ]);
        }
        $adminRole = $tenant->roles()->create([
            'name' => 'User Administrator',
            'code' => 'user-administrator',
        ]);
        $adminRole->permissions()->attach(array_map(
            fn (Permission $permission) => $permission->id,
            array_values($permissions),
        ));
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $administrator->id,
            'role_id' => $adminRole->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $inviteeRole = $tenant->roles()->create([
            'name' => 'Finance Analyst',
            'code' => 'finance-analyst',
        ]);
        $inviteeRole->permissions()->attach([
            $permissions['users.view']->id,
            $permissions['users.view_activity']->id,
        ]);

        return [$tenant, $administrator, $inviteeRole];
    }
}
