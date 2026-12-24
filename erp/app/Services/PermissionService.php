<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PermissionService
{
    public function allows(User $user, Tenant $tenant, string $permissionCode): bool
    {
        if (! $this->hasActiveMembership($user, $tenant)) {
            return false;
        }

        $permission = Permission::query()
            ->where('scope', 'tenant')
            ->where('code', $permissionCode)
            ->first();

        if (! $permission) {
            return false;
        }

        $isOwner = DB::table('user_roles')
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_roles.role_id')
                    ->on('roles.tenant_id', '=', 'user_roles.tenant_id');
            })
            ->where('user_roles.tenant_id', $tenant->id)
            ->where('user_roles.user_id', $user->id)
            ->where('roles.is_owner_role', true)
            ->where('roles.is_active', true)
            ->exists();

        if ($isOwner && $permission->is_owner_protected) {
            return true;
        }

        $override = DB::table('user_permission_overrides')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('permission_id', $permission->id)
            ->value('effect');

        if ($override === 'deny') {
            return false;
        }

        if ($override === 'allow') {
            return ! $permission->is_owner_protected;
        }

        return DB::table('user_roles')
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_roles.role_id')
                    ->on('roles.tenant_id', '=', 'user_roles.tenant_id');
            })
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->where('user_roles.tenant_id', $tenant->id)
            ->where('user_roles.user_id', $user->id)
            ->where('roles.is_active', true)
            ->where('role_permissions.permission_id', $permission->id)
            ->exists();
    }

    /**
     * @return list<string>
     */
    public function effectiveCodes(User $user, Tenant $tenant): array
    {
        if (! $this->hasActiveMembership($user, $tenant)) {
            return [];
        }

        $codes = DB::table('user_roles')
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_roles.role_id')
                    ->on('roles.tenant_id', '=', 'user_roles.tenant_id');
            })
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('user_roles.tenant_id', $tenant->id)
            ->where('user_roles.user_id', $user->id)
            ->where('roles.is_active', true)
            ->where('permissions.scope', 'tenant')
            ->pluck('permissions.code')
            ->all();

        $isOwner = DB::table('user_roles')
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_roles.role_id')
                    ->on('roles.tenant_id', '=', 'user_roles.tenant_id');
            })
            ->where('user_roles.tenant_id', $tenant->id)
            ->where('user_roles.user_id', $user->id)
            ->where('roles.is_owner_role', true)
            ->where('roles.is_active', true)
            ->exists();

        if ($isOwner) {
            $codes = array_merge(
                $codes,
                Permission::query()->where('scope', 'tenant')->where('is_owner_protected', true)->pluck('code')->all(),
            );
        }

        $overrides = DB::table('user_permission_overrides')
            ->join('permissions', 'permissions.id', '=', 'user_permission_overrides.permission_id')
            ->where('user_permission_overrides.tenant_id', $tenant->id)
            ->where('user_permission_overrides.user_id', $user->id)
            ->where('permissions.scope', 'tenant')
            ->get(['permissions.code', 'permissions.is_owner_protected', 'user_permission_overrides.effect']);

        $effective = array_fill_keys($codes, true);

        foreach ($overrides as $override) {
            if ($override->is_owner_protected && $isOwner) {
                continue;
            }

            if ($override->effect === 'deny') {
                unset($effective[$override->code]);
            } elseif ($override->effect === 'allow' && ! $override->is_owner_protected) {
                $effective[$override->code] = true;
            }
        }

        return array_keys($effective);
    }

    private function hasActiveMembership(User $user, Tenant $tenant): bool
    {
        if ($tenant->status !== 'active') {
            return false;
        }

        return $user->tenantMemberships()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('account_expires_at')->orWhere('account_expires_at', '>', now()))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }
}
