<?php

namespace Tests\Feature;

use App\Models\PlatformRole;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserSecuritySetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreatePlatformSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_platform_super_admin_with_no_tenant_membership(): void
    {
        $this->artisan('platform:super-admin:create')
            ->expectsQuestion('Platform administrator full name', 'Primary Platform Admin')
            ->expectsQuestion('Platform administrator email', 'Platform.Admin@example.com')
            ->expectsQuestion('Platform administrator password', 'PlatformSecure123')
            ->expectsQuestion('Confirm password', 'PlatformSecure123')
            ->assertExitCode(0);

        $user = User::query()->where('email', 'platform.admin@example.com')->firstOrFail();

        $this->assertSame('Primary Platform Admin', $user->name);
        $this->assertTrue(Hash::check('PlatformSecure123', $user->password));
        $this->assertFalse((bool) $user->is_admin);
        $this->assertFalse($user->tenantMemberships()->exists());
        $this->assertTrue($user->platformRoles()
            ->where('platform_roles.code', 'platform-super-admin')
            ->where('platform_roles.is_active', true)
            ->exists());
        $this->assertSame(1, UserSecuritySetting::query()->where('user_id', $user->id)->count());
        $this->assertTrue($user->securitySettings()->exists());
        $this->assertSame('user_id', (new UserSecuritySetting)->getKeyName());
        $this->assertFalse((new UserSecuritySetting)->getIncrementing());

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => null,
            'target_user_id' => $user->id,
            'action' => 'platform.super_admin.created',
            'module' => 'platform_users',
        ]);
        $this->assertDatabaseMissing('audit_logs', ['old_values->password' => 'PlatformSecure123']);
    }

    public function test_security_settings_use_user_id_as_primary_key_and_do_not_duplicate(): void
    {
        $user = User::factory()->create();

        UserSecuritySetting::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['failed_login_attempts' => 0, 'password_changed_at' => now()],
        );
        UserSecuritySetting::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['failed_login_attempts' => 0, 'password_changed_at' => now()],
        );

        $this->assertSame(1, UserSecuritySetting::query()->where('user_id', $user->id)->count());
        $setting = UserSecuritySetting::query()->findOrFail($user->id);
        $this->assertSame($user->id, $setting->user_id);
        $this->assertTrue($user->securitySettings()->is($setting));
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'existing@example.com']);

        $this->artisan('platform:super-admin:create')
            ->expectsQuestion('Platform administrator full name', 'Duplicate Admin')
            ->expectsQuestion('Platform administrator email', 'existing@example.com')
            ->expectsQuestion('Platform administrator password', 'PlatformSecure123')
            ->expectsQuestion('Confirm password', 'PlatformSecure123')
            ->assertExitCode(1);

        $this->assertSame(1, User::query()->where('email', 'existing@example.com')->count());
    }

    public function test_invalid_password_is_rejected(): void
    {
        $this->artisan('platform:super-admin:create')
            ->expectsQuestion('Platform administrator full name', 'Invalid Password Admin')
            ->expectsQuestion('Platform administrator email', 'invalid-password@example.com')
            ->expectsQuestion('Platform administrator password', 'short')
            ->expectsQuestion('Confirm password', 'different')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'invalid-password@example.com']);
    }

    public function test_existing_first_super_admin_blocks_bootstrap_without_explicit_additional_option(): void
    {
        $role = PlatformRole::query()->create([
            'name' => 'Platform Super Admin',
            'code' => 'platform-super-admin',
            'is_system' => true,
            'is_protected' => true,
            'is_active' => true,
        ]);
        $existing = User::factory()->create();
        $existing->platformRoles()->attach($role->id);

        $this->artisan('platform:super-admin:create')
            ->assertExitCode(1);

        $this->assertSame(1, $existing->platformRoles()->count());
    }

    public function test_explicit_additional_super_admin_creation_is_supported(): void
    {
        $role = PlatformRole::query()->create([
            'name' => 'Platform Super Admin',
            'code' => 'platform-super-admin',
            'is_system' => true,
            'is_protected' => true,
            'is_active' => true,
        ]);
        $existing = User::factory()->create();
        $existing->platformRoles()->attach($role->id);

        $this->artisan('platform:super-admin:create', ['--allow-additional' => true])
            ->expectsQuestion('Platform administrator full name', 'Additional Platform Admin')
            ->expectsQuestion('Platform administrator email', 'additional-platform@example.com')
            ->expectsQuestion('Platform administrator password', 'PlatformSecure123')
            ->expectsQuestion('Confirm password', 'PlatformSecure123')
            ->assertExitCode(0);

        $additional = User::query()->where('email', 'additional-platform@example.com')->firstOrFail();
        $this->assertTrue($additional->platformRoles()->whereKey($role->id)->exists());
        $this->assertFalse($additional->tenantMemberships()->exists());
    }

    public function test_tenant_role_assignment_does_not_grant_platform_role(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'Tenant Role Boundary',
            'slug' => 'tenant-role-boundary',
        ]);
        $tenantUser = User::factory()->create();
        $tenant->memberships()->create([
            'user_id' => $tenantUser->id,
            'status' => 'active',
        ]);
        $tenantRole = Role::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Company Administrator',
            'code' => 'company-administrator',
        ]);
        DB::table('user_roles')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $tenantUser->id,
            'role_id' => $tenantRole->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue($tenantUser->tenantMemberships()->exists());
        $this->assertTrue($tenantUser->rolesForTenant($tenant)->whereKey($tenantRole->id)->exists());
        $this->assertFalse($tenantUser->platformRoles()->exists());
    }
}
