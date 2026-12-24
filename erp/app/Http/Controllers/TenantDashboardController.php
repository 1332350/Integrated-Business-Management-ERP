<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Models\User;
use App\Services\LocationAccessService;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantDashboardController extends Controller
{
    public function __invoke(
        Request $request,
        LocationAccessService $locations,
        PermissionService $permissions,
    ): View
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);

        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $companies = $tenant->companies()->with(['branches.warehouses'])->orderBy('company_code')->get();
        $company = $companies->first();
        $companyIds = $companies->modelKeys();
        $branches = Branch::query()->whereIn('company_id', $companyIds)->where('is_active', true)->get();
        $accessibleBranches = $branches
            ->filter(fn (Branch $branch) => $locations->canAccessBranch($user, $tenant, $branch))
            ->values();
        $accessibleWarehouses = Warehouse::query()
            ->whereHas('branch', fn ($query) => $query->whereIn('company_id', $companyIds))
            ->where('is_active', true)
            ->get()
            ->filter(fn (Warehouse $warehouse) => $locations->canAccessWarehouse($user, $tenant, $warehouse))
            ->values();

        $activeBranch = $branches->firstWhere('id', (int) $request->session()->get('active_branch_id'));
        if ($activeBranch && ! $locations->canAccessBranch($user, $tenant, $activeBranch)) {
            $request->session()->forget('active_branch_id');
            $activeBranch = null;
        }
        $activeWarehouse = $accessibleWarehouses->firstWhere('id', (int) $request->session()->get('active_warehouse_id'));
        if (! $activeWarehouse && $request->session()->has('active_warehouse_id')) {
            $request->session()->forget('active_warehouse_id');
        }

        return view('tenants.dashboard', [
            'tenant' => $tenant,
            'companies' => $companies,
            'company' => $company,
            'headOffice' => $company?->branches->firstWhere('branch_type', 'head_office'),
            'activeBranch' => $activeBranch,
            'activeWarehouse' => $activeWarehouse,
            'companyCount' => count($companyIds),
            'branchCount' => $accessibleBranches->count(),
            'activeBranchCount' => $accessibleBranches->count(),
            'warehouseCount' => $accessibleWarehouses->count(),
            'activeUserCount' => $tenant->memberships()->where('status', 'active')->count(),
            'pendingInvitationCount' => $tenant->memberships()->where('status', 'invited')->count(),
            'canEditCompany' => $permissions->allows($user, $tenant, 'company.profile.edit'),
            'canManageBranches' => $permissions->allows($user, $tenant, 'branches.view'),
            'canManageWarehouses' => $permissions->allows($user, $tenant, 'warehouses.view'),
            'canManageUsers' => $permissions->allows($user, $tenant, 'users.view'),
            'canManageRoles' => $permissions->allows($user, $tenant, 'roles.view'),
            'recentActivities' => $permissions->allows($user, $tenant, 'audit_logs.view')
                ? AuditLog::query()
                    ->where('tenant_id', $tenant->id)
                    ->with('actor:id,name')
                    ->latest('occurred_at')
                    ->limit(8)
                    ->get()
                : collect(),
        ]);
    }
}
