<?php

namespace App\Http\Controllers;

use App\Http\Requests\WarehouseRequest;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\UserAccessPolicy;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\LocationAccessService;
use App\Services\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function __construct(
        private readonly LocationAccessService $locationAccess,
        private readonly PermissionService $permissions,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->input('search');
        $branchFilter = $request->query->has('branch_id')
            ? $request->query('branch_id')
            : session('active_branch_id');
        $selectedBranchId = is_string($branchFilter) || is_int($branchFilter) ? (string) $branchFilter : '';

        $tenant = $request->attributes->get('tenant');
        $warehouses = Warehouse::query()
            ->when($tenant instanceof Tenant, function ($query) use ($tenant, $request): void {
                $query->whereHas('branch.company', fn ($company) => $company->where('tenant_id', $tenant->id));
                $explicitBranchFilter = $request->query->has('branch_id');
                $activeBranchId = (int) $request->session()->get('active_branch_id');
                if (! $explicitBranchFilter && $activeBranchId > 0) {
                    $query->where('branch_id', $activeBranchId);
                }
                $policy = UserAccessPolicy::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('user_id', $request->user()->id)
                    ->first();
                if (! $policy?->all_warehouses && ! $this->locationAccess->isOwner($tenant, $request->user())) {
                    $query->whereExists(function ($subquery) use ($tenant, $request): void {
                        $subquery->selectRaw('1')->from('user_warehouse_access')
                            ->whereColumn('user_warehouse_access.warehouse_id', 'warehouses.id')
                            ->where('tenant_id', $tenant->id)
                            ->where('user_id', $request->user()->id);
                    });
                }
            })
            ->when(! $tenant instanceof Tenant, fn ($query) => $query->whereHas(
                'branch.company',
                fn ($company) => $company->whereNull('tenant_id'),
            ))
            ->with('branch:id,branch_code,branch_name')
            ->when(is_string($search) && trim($search) !== '', function ($query) use ($search): void {
                $search = '%'.Str::lower(trim($search)).'%';
                $query->where(function ($query) use ($search): void {
                    $query->whereRaw('LOWER(warehouse_code) LIKE ?', [$search])
                        ->orWhereRaw('LOWER(warehouse_name) LIKE ?', [$search]);
                });
            })
            ->when(ctype_digit($selectedBranchId), function ($query) use ($selectedBranchId): void {
                $query->where('branch_id', (int) $selectedBranchId);
            })
            ->when(in_array($request->input('status'), ['active', 'inactive'], true), function ($query) use ($request): void {
                $query->where('is_active', $request->input('status') === 'active');
            })
            ->orderBy('warehouse_code')
            ->paginate(15)
            ->withQueryString();

        $branches = Branch::query()
            ->when($tenant instanceof Tenant, fn ($query) => $query->whereHas(
                'company',
                fn ($company) => $company->where('tenant_id', $tenant->id),
            ))
            ->when(! $tenant instanceof Tenant, fn ($query) => $query->whereHas(
                'company',
                fn ($company) => $company->whereNull('tenant_id'),
            ))
            ->when($tenant instanceof Tenant && ! $this->locationAccess->isOwner($tenant, $request->user()), function ($query) use ($tenant, $request): void {
                $policy = UserAccessPolicy::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('user_id', $request->user()->id)
                    ->first();
                if (! $policy?->all_branches) {
                    $query->whereExists(function ($subquery) use ($tenant, $request): void {
                        $subquery->selectRaw('1')->from('user_branch_access')
                            ->whereColumn('user_branch_access.branch_id', 'branches.id')
                            ->where('tenant_id', $tenant->id)
                            ->where('user_id', $request->user()->id);
                    });
                }
            })
            ->orderBy('branch_name')->get(['id', 'branch_code', 'branch_name']);

        return view('warehouses.index', [
            'warehouses' => $warehouses,
            'branches' => $branches,
            'selectedBranchId' => $selectedBranchId,
            'canCreate' => $tenant instanceof Tenant
                ? $this->permissions->allows($request->user(), $tenant, 'warehouses.create')
                : false,
            'canEdit' => $tenant instanceof Tenant
                ? $this->permissions->allows($request->user(), $tenant, 'warehouses.edit')
                : false,
            'canDelete' => $tenant instanceof Tenant
                ? $this->permissions->allows($request->user(), $tenant, 'warehouses.delete')
                : false,
        ]);
    }

    public function create(): View
    {
        $tenant = request()->attributes->get('tenant');
        $branches = Branch::query()
            ->when($tenant instanceof Tenant, fn ($query) => $query->whereHas(
                'company',
                fn ($company) => $company->where('tenant_id', $tenant->id),
            ))
            ->when(! $tenant instanceof Tenant, fn ($query) => $query->whereHas(
                'company',
                fn ($company) => $company->whereNull('tenant_id'),
            ))
            ->when($tenant instanceof Tenant && ! $this->locationAccess->isOwner($tenant, request()->user()), function ($query) use ($tenant): void {
                $policy = UserAccessPolicy::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('user_id', request()->user()->id)
                    ->first();
                if (! $policy?->all_branches) {
                    $query->whereExists(function ($subquery) use ($tenant): void {
                        $subquery->selectRaw('1')->from('user_branch_access')
                            ->whereColumn('user_branch_access.branch_id', 'branches.id')
                            ->where('tenant_id', $tenant->id)
                            ->where('user_id', request()->user()->id);
                    });
                }
            })
            ->orderBy('branch_name')->get(['id', 'branch_code', 'branch_name']);

        return view('warehouses.create', [
            'warehouse' => new Warehouse,
            'branches' => $branches,
            'activeBranchId' => session('active_branch_id'),
        ]);
    }

    public function store(WarehouseRequest $request, AuditService $audit): RedirectResponse
    {
        $tenant = $request->attributes->get('tenant');
        if ($tenant instanceof Tenant) {
            $validBranch = Branch::query()
                ->whereKey($request->integer('branch_id'))
                ->whereHas('company', fn ($company) => $company->where('tenant_id', $tenant->id))
                ->exists();
            abort_unless($validBranch, 404);
        } else {
            $validBranch = Branch::query()
                ->whereKey($request->integer('branch_id'))
                ->whereHas('company', fn ($company) => $company->whereNull('tenant_id'))
                ->exists();
            abort_unless($validBranch, 404);
        }
        $warehouse = new Warehouse($request->validated());
        $warehouse->branch()->associate(Branch::query()->findOrFail($request->integer('branch_id')));
        $warehouse->tenant_id = $tenant instanceof Tenant ? $tenant->id : null;
        $warehouse->save();
        $audit->record(
            $tenant instanceof Tenant ? $tenant : null,
            $request->user(),
            'branch.warehouse.created',
            'warehouses',
            $warehouse,
            null,
            ['warehouse_code' => $warehouse->warehouse_code, 'warehouse_name' => $warehouse->warehouse_name, 'branch_id' => $warehouse->branch_id],
        );

        return redirect()->route('warehouses.show', $warehouse)->with('status', 'Warehouse created.');
    }

    public function show(Warehouse $warehouse): View
    {
        return view('warehouses.show', [
            'warehouse' => $warehouse->load('branch:id,branch_code,branch_name'),
        ]);
    }

    public function edit(Warehouse $warehouse): View
    {
        $tenant = request()->attributes->get('tenant');
        $branches = Branch::query()
            ->when($tenant instanceof Tenant, fn ($query) => $query->whereHas(
                'company',
                fn ($company) => $company->where('tenant_id', $tenant->id),
            ))
            ->when($tenant instanceof Tenant && ! $this->locationAccess->isOwner($tenant, request()->user()), function ($query) use ($tenant): void {
                $policy = UserAccessPolicy::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('user_id', request()->user()->id)
                    ->first();
                if (! $policy?->all_branches) {
                    $query->whereExists(function ($subquery) use ($tenant): void {
                        $subquery->selectRaw('1')->from('user_branch_access')
                            ->whereColumn('user_branch_access.branch_id', 'branches.id')
                            ->where('tenant_id', $tenant->id)
                            ->where('user_id', request()->user()->id);
                    });
                }
            })
            ->orderBy('branch_name')->get(['id', 'branch_code', 'branch_name']);

        return view('warehouses.edit', [
            'warehouse' => $warehouse,
            'branches' => $branches,
            'activeBranchId' => session('active_branch_id'),
        ]);
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse, AuditService $audit): RedirectResponse
    {
        $tenant = $request->attributes->get('tenant');
        if ($tenant instanceof Tenant) {
            $validBranch = Branch::query()
                ->whereKey($request->integer('branch_id'))
                ->whereHas('company', fn ($company) => $company->where('tenant_id', $tenant->id))
                ->exists();
            abort_unless($validBranch, 404);
        } else {
            $validBranch = Branch::query()
                ->whereKey($request->integer('branch_id'))
                ->whereHas('company', fn ($company) => $company->whereNull('tenant_id'))
                ->exists();
            abort_unless($validBranch, 404);
        }
        $oldValues = $warehouse->only(['warehouse_code', 'warehouse_name', 'warehouse_type', 'branch_id', 'address', 'warehouse_manager', 'is_active']);
        $oldStatus = (bool) $warehouse->is_active;
        $warehouse->fill($request->validated());
        $warehouse->branch()->associate(Branch::query()->findOrFail($request->integer('branch_id')));
        $warehouse->save();
        if ($oldStatus !== (bool) $warehouse->is_active) {
            $audit->record(
                $tenant instanceof Tenant ? $tenant : null,
                $request->user(),
                'branch.warehouse.status_changed',
                'warehouses',
                $warehouse,
                ['is_active' => $oldStatus],
                ['is_active' => (bool) $warehouse->is_active],
            );
        }
        $audit->record(
            $tenant instanceof Tenant ? $tenant : null,
            $request->user(),
            'branch.warehouse.updated',
            'warehouses',
            $warehouse,
            $oldValues,
            $warehouse->only(array_keys($oldValues)),
        );

        return redirect()->route('warehouses.show', $warehouse)->with('status', 'Warehouse updated.');
    }

    public function destroy(Warehouse $warehouse, Request $request, AuditService $audit): RedirectResponse
    {
        $tenant = $request->attributes->get('tenant');
        $oldValues = $warehouse->only(['warehouse_code', 'warehouse_name', 'branch_id', 'is_active']);
        $warehouse->delete();
        $audit->record(
            $tenant instanceof Tenant ? $tenant : null,
            $request->user(),
            'branch.warehouse.deleted',
            'warehouses',
            null,
            $oldValues,
            null,
        );

        return redirect()->route('warehouses.index')->with('status', 'Warehouse deleted.');
    }

    public function setStatus(Warehouse $warehouse, Request $request, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);
        $tenant = $request->attributes->get('tenant');
        $tenantId = $tenant instanceof Tenant ? $tenant : null;

        $oldStatus = (bool) $warehouse->is_active;
        $warehouse->is_active = $request->boolean('is_active');
        $warehouse->save();

        if ($oldStatus !== (bool) $warehouse->is_active) {
            $audit->record(
                $tenantId,
                $request->user(),
                'branch.warehouse.status_changed',
                'warehouses',
                $warehouse,
                ['is_active' => $oldStatus],
                ['is_active' => (bool) $warehouse->is_active],
            );
        }

        return back()->with('status', $warehouse->is_active ? 'Warehouse activated.' : 'Warehouse deactivated.');
    }
}
