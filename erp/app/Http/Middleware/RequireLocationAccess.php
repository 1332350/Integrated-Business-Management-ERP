<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\LocationAccessService;
use App\Services\PermissionService;
use App\Services\TenantContextService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireLocationAccess
{
    public function __construct(
        private readonly TenantContextService $tenants,
        private readonly LocationAccessService $locations,
        private readonly PermissionService $permissions,
    ) {}

    public function handle(Request $request, Closure $next, string $kind, string $action): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        if ($this->isLegacyAdministrator($user)) {
            $resource = $request->route($kind);
            if (($resource instanceof Branch || $resource instanceof Warehouse) && ! $this->belongsToUnassignedCompany($resource)) {
                abort(404);
            }

            return $next($request);
        }

        $tenant = $this->tenants->current($user);
        abort_unless($tenant instanceof Tenant, 403, 'An active tenant context is required.');

        $resource = $request->route($kind);
        if ($resource instanceof Branch || $resource instanceof Warehouse) {
            if (! $this->belongsToTenant($tenant, $resource)) {
                abort(404);
            }

            $allowed = $action === 'view'
                ? $this->canView($user, $tenant, $kind, $resource)
                : $this->canWrite($user, $tenant, $kind, $resource, $action);

            abort_unless($allowed, 403, 'You do not have access to this location.');

            $request->attributes->set('tenant', $tenant);
            return $next($request);
        }

        if (! $this->canManageNewLocation($user, $tenant, $kind, $action, $request)) {
            abort(403, 'You do not have permission to manage this location.');
        }

        $request->attributes->set('tenant', $tenant);
        return $next($request);
    }

    private function isLegacyAdministrator(User $user): bool
    {
        return (bool) $user->is_admin && ! $user->tenantMemberships()->exists();
    }

    private function belongsToTenant(Tenant $tenant, Branch|Warehouse $resource): bool
    {
        if ($resource instanceof Branch) {
            return $resource->company()->where('tenant_id', $tenant->id)->exists();
        }

        return $resource->branch()
            ->whereHas('company', fn ($query) => $query->where('tenant_id', $tenant->id))
            ->exists();
    }

    private function belongsToUnassignedCompany(Branch|Warehouse $resource): bool
    {
        if ($resource instanceof Branch) {
            return $resource->company()->whereNull('tenant_id')->exists();
        }

        return $resource->branch()
            ->whereHas('company', fn ($query) => $query->whereNull('tenant_id'))
            ->exists();
    }

    private function canView(User $user, Tenant $tenant, string $kind, Branch|Warehouse $resource): bool
    {
        $permission = $kind === 'branch' ? 'branches.view' : 'warehouses.view';
        $branchId = $kind === 'branch'
            ? (int) $resource->id
            : (int) $resource->branch_id;
        if (! $this->permissions->allowsForBranch($user, $tenant, $branchId, $permission)) {
            return false;
        }

        return $kind === 'branch'
            ? $this->locations->canAccessBranch($user, $tenant, $resource)
            : $this->locations->canAccessWarehouse($user, $tenant, $resource);
    }

    private function canWrite(User $user, Tenant $tenant, string $kind, Branch|Warehouse $resource, string $action): bool
    {
        $permission = match ($action) {
            'create' => $kind === 'branch' ? 'branches.create' : 'warehouses.create',
            'delete' => $kind === 'branch' ? 'branches.delete' : 'warehouses.delete',
            default => $kind === 'branch' ? 'branches.edit' : 'warehouses.edit',
        };
        $branchId = $kind === 'branch'
            ? (int) $resource->id
            : (int) $resource->branch_id;
        if (! $this->permissions->allowsForBranch($user, $tenant, $branchId, $permission)) {
            return false;
        }

        return $kind === 'branch'
            ? $this->locations->canAccessBranch($user, $tenant, $resource, true)
            : $this->locations->canAccessWarehouse($user, $tenant, $resource, true);
    }

    private function canManageNewLocation(User $user, Tenant $tenant, string $kind, string $action, Request $request): bool
    {
        if (! in_array($action, ['view', 'create'], true)) {
            return false;
        }
        $permission = $kind === 'branch'
            ? ($action === 'view' ? 'branches.view' : 'branches.create')
            : ($action === 'view' ? 'warehouses.view' : 'warehouses.create');
        $activeBranchId = (int) $request->session()->get('active_branch_id');
        if ($activeBranchId > 0
            && ! $this->permissions->allowsForBranch($user, $tenant, $activeBranchId, $permission)) {
            return false;
        }
        if ($activeBranchId === 0
            && ! $this->permissions->allows($user, $tenant, $permission)) {
            return false;
        }

        if ($action === 'view') {
            return true;
        }

        if ($kind === 'branch') {
            $policy = \App\Models\UserAccessPolicy::query()
                ->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();

            return $this->locations->isOwner($tenant, $user)
                || (($policy?->all_branches && ! $policy->all_branches_read_only)
                    && $this->permissions->allowsForBranch($user, $tenant, $activeBranchId, $permission));
        }

        $branchId = (int) $request->input('branch_id');
        $branch = Branch::query()->find($branchId);
        if (! $branch) {
            return false;
        }

        return $this->locations->canAccessBranch($user, $tenant, $branch, true)
            && $this->permissions->allowsForBranch($user, $tenant, $branch->id, 'warehouses.create');
    }
}
