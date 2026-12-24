<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PlatformRole;
use App\Models\RoleTemplate;
use Database\Seeders\ErpAccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_access_control_seeder_installs_scoped_catalogue_and_system_templates_idempotently(): void
    {
        $this->seed(ErpAccessControlSeeder::class);
        $permissionCount = Permission::query()->count();
        $templateCount = RoleTemplate::query()->count();
        $platformRoleCount = PlatformRole::query()->count();

        $this->seed(ErpAccessControlSeeder::class);

        $this->assertSame($permissionCount, Permission::query()->count());
        $this->assertSame($templateCount, RoleTemplate::query()->count());
        $this->assertSame($platformRoleCount, PlatformRole::query()->count());
        $this->assertSame(13, $templateCount);
        $this->assertSame(4, $platformRoleCount);
        $this->assertTrue(Permission::query()->where('code', 'purchasing.purchase_orders.approve')->where('scope', 'tenant')->exists());
        $this->assertTrue(Permission::query()->where('code', 'platform.tenants.create')->where('scope', 'platform')->exists());
        $this->assertFalse(Permission::query()->where('code', 'platform.tenants.create')->where('scope', 'tenant')->exists());
        $this->assertGreaterThan(
            0,
            PlatformRole::query()->where('code', 'platform-super-admin')->firstOrFail()->permissions()->count(),
        );
        $this->assertSame(
            0,
            PlatformRole::query()->withCount('users')->get()->sum('users_count'),
            'Seeding must not grant platform access to any existing user.',
        );
    }
}
