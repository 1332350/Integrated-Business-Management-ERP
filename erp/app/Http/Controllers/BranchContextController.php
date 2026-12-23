<?php

namespace App\Http\Controllers;

use App\Http\Requests\BranchContextRequest;
use App\Models\Branch;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;

class BranchContextController extends Controller
{
    public function update(BranchContextRequest $request): RedirectResponse
    {
        $branchId = $request->validated('branch_id');

        if ($branchId === null) {
            $request->session()->forget('active_branch_id');

            return back()->with('status', 'Branch context cleared. Showing all branches.');
        }

        $branch = Branch::query()
            ->where('company_id', Company::query()->value('id'))
            ->where('is_active', true)
            ->findOrFail($branchId);

        $request->session()->put('active_branch_id', $branch->id);

        return back()->with('status', "Branch context set to {$branch->branch_name}.");
    }
}
