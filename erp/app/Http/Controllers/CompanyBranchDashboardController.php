<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Warehouse;
use Illuminate\View\View;

class CompanyBranchDashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('dashboard', [
            'company' => Company::query()->first(),
            'totalBranches' => Branch::query()->count(),
            'activeBranches' => Branch::query()->where('is_active', true)->count(),
            'inactiveBranches' => Branch::query()->where('is_active', false)->count(),
            'totalWarehouses' => Warehouse::query()->count(),
            'branches' => Branch::query()
                ->withCount('warehouses')
                ->orderBy('branch_code')
                ->paginate(10, ['*'], 'branches_page')
                ->withQueryString(),
            'warehouses' => Warehouse::query()
                ->with('branch:id,branch_code,branch_name')
                ->orderBy('warehouse_code')
                ->paginate(10, ['*'], 'warehouses_page')
                ->withQueryString(),
        ]);
    }
}
