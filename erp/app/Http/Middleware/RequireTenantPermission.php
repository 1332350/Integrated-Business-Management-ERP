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
        abort_unless($this->permissions->allows($user, $tenant, $permission), 403);

        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }
}
