<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class PlatformPermissionService
{
    public function allows(User $user, string $permissionCode): bool
    {
        return DB::table('platform_role_user')
            ->join('platform_roles', 'platform_roles.id', '=', 'platform_role_user.platform_role_id')
            ->join('platform_role_permissions', 'platform_role_permissions.platform_role_id', '=', 'platform_roles.id')
            ->join('permissions', 'permissions.id', '=', 'platform_role_permissions.permission_id')
            ->where('platform_role_user.user_id', $user->id)
            ->where('platform_roles.is_active', true)
            ->where('permissions.scope', 'platform')
            ->where('permissions.code', $permissionCode)
            ->exists();
    }

    /**
     * @return list<string>
     */
    public function effectiveCodes(User $user): array
    {
        return DB::table('platform_role_user')
            ->join('platform_roles', 'platform_roles.id', '=', 'platform_role_user.platform_role_id')
            ->join('platform_role_permissions', 'platform_role_permissions.platform_role_id', '=', 'platform_roles.id')
            ->join('permissions', 'permissions.id', '=', 'platform_role_permissions.permission_id')
            ->where('platform_role_user.user_id', $user->id)
            ->where('platform_roles.is_active', true)
            ->where('permissions.scope', 'platform')
            ->distinct()
            ->orderBy('permissions.code')
            ->pluck('permissions.code')
            ->all();
    }
}
