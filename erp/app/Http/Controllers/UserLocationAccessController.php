<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserAccessPolicy;
use App\Models\UserBranchAccess;
use App\Models\UserWarehouseAccess;
use App\Models\Warehouse;
use App\Services\LocationAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserLocationAccessController extends Controller
{
    public function __construct(private readonly LocationAccessService $access) {}

    public function editBranches(Request $request, int $user): View
    {
        $tenant = $this->tenant($request);
        $target = $this->findUser($tenant, $user);
        $branches = Branch::query()->where('is_active', true)
            ->whereHas('company', fn ($query) => $query->where('tenant_id', $tenant->id))
            ->with('company:id,name')->orderBy('branch_name')->get();
        $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->first();
        $selectedAccess = UserBranchAccess::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)
            ->pluck('access_level', 'branch_id')->all();

        return view('users.access.branches', compact('tenant', 'target', 'branches', 'policy', 'selectedAccess'));
    }

    public function updateBranches(Request $request, int $user): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate([
            'branch_access' => ['nullable', 'array'],
            'branch_access.*' => ['nullable', 'in:manage,read_only'],
            'all_branches' => ['nullable', 'boolean'],
            'all_branches_read_only' => ['nullable', 'boolean'],
            'default_branch_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->access->configureBranches(
            $tenant,
            $this->user($request),
            $this->findUser($tenant, $user),
            array_filter($validated['branch_access'] ?? [], fn ($level) => $level !== null && $level !== ''),
            $request->boolean('all_branches'),
            $request->boolean('all_branches_read_only'),
            isset($validated['default_branch_id']) ? (int) $validated['default_branch_id'] : null,
            $validated['reason'] ?? null,
        );

        return back()->with('status', 'Branch access updated.');
    }

    public function editWarehouses(Request $request, int $user): View
    {
        $tenant = $this->tenant($request);
        $target = $this->findUser($tenant, $user);
        $warehouses = Warehouse::query()->where('is_active', true)
            ->whereHas('branch.company', fn ($query) => $query->where('tenant_id', $tenant->id))
            ->with('branch:id,branch_name')->orderBy('warehouse_name')->get();
        $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->first();
        $selectedAccess = UserWarehouseAccess::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)
            ->pluck('access_level', 'warehouse_id')->all();

        return view('users.access.warehouses', compact('tenant', 'target', 'warehouses', 'policy', 'selectedAccess'));
    }

    public function updateWarehouses(Request $request, int $user): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate([
            'warehouse_access' => ['nullable', 'array'],
            'warehouse_access.*' => ['nullable', 'in:manage,read_only'],
            'all_warehouses' => ['nullable', 'boolean'],
            'all_warehouses_read_only' => ['nullable', 'boolean'],
            'default_warehouse_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->access->configureWarehouses(
            $tenant,
            $this->user($request),
            $this->findUser($tenant, $user),
            array_filter($validated['warehouse_access'] ?? [], fn ($level) => $level !== null && $level !== ''),
            $request->boolean('all_warehouses'),
            $request->boolean('all_warehouses_read_only'),
            isset($validated['default_warehouse_id']) ? (int) $validated['default_warehouse_id'] : null,
            $validated['reason'] ?? null,
        );

        return back()->with('status', 'Warehouse access updated.');
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function findUser(Tenant $tenant, int $user): User
    {
        return User::query()->whereHas('tenantMemberships', fn ($query) => $query->where('tenant_id', $tenant->id))
            ->findOrFail($user);
    }
}
