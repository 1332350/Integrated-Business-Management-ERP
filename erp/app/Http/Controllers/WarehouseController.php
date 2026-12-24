<?php

namespace App\Http\Controllers;

use App\Http\Requests\WarehouseRequest;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Models\Tenant;
use App\Models\UserAccessPolicy;
use App\Services\LocationAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function __construct(private readonly LocationAccessService $locationAccess) {}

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
            ->orderBy('branch_name')->get(['id', 'branch_code', 'branch_name']);

        return view('warehouses.index', [
            'warehouses' => $warehouses,
            'branches' => $branches,
            'selectedBranchId' => $selectedBranchId,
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
            ->orderBy('branch_name')->get(['id', 'branch_code', 'branch_name']);

        return view('warehouses.create', [
            'warehouse' => new Warehouse,
            'branches' => $branches,
            'activeBranchId' => session('active_branch_id'),
        ]);
    }

    public function store(WarehouseRequest $request): RedirectResponse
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
        $warehouse = Warehouse::query()->create($request->validated());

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
            ->orderBy('branch_name')->get(['id', 'branch_code', 'branch_name']);

        return view('warehouses.edit', [
            'warehouse' => $warehouse,
            'branches' => $branches,
            'activeBranchId' => session('active_branch_id'),
        ]);
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse): RedirectResponse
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
        $warehouse->update($request->validated());

        return redirect()->route('warehouses.show', $warehouse)->with('status', 'Warehouse updated.');
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        $warehouse->delete();

        return redirect()->route('warehouses.index')->with('status', 'Warehouse deleted.');
    }
}
