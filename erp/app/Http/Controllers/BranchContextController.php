<?php

namespace App\Http\Controllers;

use App\Http\Requests\BranchContextRequest;
use App\Models\Branch;
use App\Models\Tenant;
use App\Services\LocationAccessService;
use App\Services\PermissionService;
use App\Services\TenantContextService;
use Illuminate\Http\RedirectResponse;

class BranchContextController extends Controller
{
    public function update(
        BranchContextRequest $request,
        TenantContextService $tenants,
        LocationAccessService $locations,
        PermissionService $permissions,
    ): RedirectResponse {
        $branchId = $request->validated('branch_id');
        $user = $request->user();
        abort_unless($user !== null, 401);
        $tenant = $tenants->current($user);
        if ($branchId === null) {
            if (! $tenant instanceof Tenant
                && (! (bool) $user->is_admin || $user->tenantMemberships()->exists())) {
                abort(403);
            }
            $request->session()->forget('active_branch_id');

            return back()->with('status', 'Branch context cleared. Showing all branches.');
        }

        $branchQuery = Branch::query()->where('is_active', true);
        if ($tenant instanceof Tenant) {
            $branchQuery->whereHas('company', fn ($query) => $query->where('tenant_id', $tenant->id));
        } elseif (! (bool) $user->is_admin || $user->tenantMemberships()->exists()) {
            abort(403);
        } else {
            $branchQuery->whereHas('company', fn ($query) => $query->whereNull('tenant_id'));
        }
        $branch = $branchQuery->findOrFail($branchId);

        if (! $tenant instanceof Tenant) {
            $request->session()->put('active_branch_id', $branch->id);

            return back()->with('status', "Branch context set to {$branch->branch_name}.");
        }
        abort_unless($locations->canAccessBranch($user, $tenant, $branch), 403, 'You do not have access to this branch.');
        abort_unless(
            $locations->isOwner($tenant, $user)
                || $locations->canAccessBranch($user, $tenant, $branch)
                || $permissions->allowsForBranch($user, $tenant, $branch->id, 'branches.switch'),
            403,
            'You do not have permission to switch branches.',
        );

        $request->session()->put('active_branch_id', $branch->id);

        return back()->with('status', "Branch context set to {$branch->branch_name}.");
    }
}
