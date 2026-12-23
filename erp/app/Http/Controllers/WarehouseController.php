<?php

namespace App\Http\Controllers;

use App\Http\Requests\WarehouseRequest;
use App\Models\Branch;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->input('search');
        $branchFilter = $request->query->has('branch_id')
            ? $request->query('branch_id')
            : session('active_branch_id');
        $selectedBranchId = is_string($branchFilter) || is_int($branchFilter) ? (string) $branchFilter : '';

        $warehouses = Warehouse::query()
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

        return view('warehouses.index', [
            'warehouses' => $warehouses,
            'branches' => Branch::query()->orderBy('branch_name')->get(['id', 'branch_code', 'branch_name']),
            'selectedBranchId' => $selectedBranchId,
        ]);
    }

    public function create(): View
    {
        return view('warehouses.create', [
            'warehouse' => new Warehouse,
            'branches' => Branch::query()->orderBy('branch_name')->get(['id', 'branch_code', 'branch_name']),
            'activeBranchId' => session('active_branch_id'),
        ]);
    }

    public function store(WarehouseRequest $request): RedirectResponse
    {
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
        return view('warehouses.edit', [
            'warehouse' => $warehouse,
            'branches' => Branch::query()->orderBy('branch_name')->get(['id', 'branch_code', 'branch_name']),
            'activeBranchId' => session('active_branch_id'),
        ]);
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->update($request->validated());

        return redirect()->route('warehouses.show', $warehouse)->with('status', 'Warehouse updated.');
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        $warehouse->delete();

        return redirect()->route('warehouses.index')->with('status', 'Warehouse deleted.');
    }
}
