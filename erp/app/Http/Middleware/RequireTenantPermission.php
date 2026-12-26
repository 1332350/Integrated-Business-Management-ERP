<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\TenantContextService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTenantPermission
{
    public function __construct(
        private readonly TenantContextService $tenants,
        private readonly PermissionService $permissions,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $tenant = $this->tenants->current($user);
        abort_unless($tenant instanceof Tenant, 403, 'An active tenant context is required.');
        $activeBranchId = (int) $request->session()->get('active_branch_id');
        $allowed = $activeBranchId > 0
            ? $this->permissions->allowsForBranch($user, $tenant, $activeBranchId, $permission)
            : $this->permissions->allows($user, $tenant, $permission);
        abort_unless($allowed, 403);

        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }
}
