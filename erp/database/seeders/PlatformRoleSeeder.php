<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\PlatformRole;
use Illuminate\Database\Seeder;

class PlatformRoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            'platform-super-admin' => [
                'name' => 'Platform Super Admin',
                'description' => 'Protected full access to SaaS platform administration.',
                'permissions' => '*',
            ],
            'platform-support-admin' => [
                'name' => 'Platform Support Admin',
                'description' => 'Manage customer support tasks without tenant-owner privileges.',
                'permissions' => [
                    'platform.dashboard.view', 'platform.tenants.view', 'platform.users.view', 'platform.users.edit',
                ],
            ],
            'saas-billing-manager' => [
                'name' => 'SaaS Billing Manager',
                'description' => 'Manage SaaS subscription administration.',
                'permissions' => [
                    'platform.dashboard.view', 'platform.tenants.view', 'platform.subscriptions.view', 'platform.subscriptions.manage',
                ],
            ],
            'platform-auditor' => [
                'name' => 'Platform Auditor',
                'description' => 'Read-only access to platform audit records.',
                'permissions' => ['platform.dashboard.view', 'platform.audit_logs.view', 'platform.audit_logs.export'],
            ],
        ];

        foreach ($roles as $code => $definition) {
            $role = PlatformRole::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'is_system' => true,
                    'is_protected' => true,
                    'is_active' => true,
                ],
            );

            $permissionCodes = $definition['permissions'] === '*'
                ? Permission::query()->where('scope', 'platform')->pluck('code')->all()
                : $definition['permissions'];
            $permissionIds = Permission::query()
                ->where('scope', 'platform')
                ->whereIn('code', $permissionCodes)
                ->pluck('id')
                ->all();

            $role->permissions()->syncWithoutDetaching($permissionIds);
        }
    }
}
