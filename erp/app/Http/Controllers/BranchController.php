<?php

namespace App\Http\Controllers;

use App\Http\Requests\BranchRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Tenant;
use App\Models\UserAccessPolicy;
use App\Services\LocationAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function __construct(private readonly LocationAccessService $locationAccess) {}

    public function index(Request $request): View
    {
        $search = $request->input('search');
        $type = $request->input('type');

        $tenant = $request->attributes->get('tenant');
        $branches = Branch::query()
            ->when($tenant instanceof Tenant, function ($query) use ($tenant, $request): void {
                $query->whereHas('company', fn ($company) => $company->where('tenant_id', $tenant->id));
                $policy = UserAccessPolicy::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('user_id', $request->user()->id)
                    ->first();
                if (! $policy?->all_branches && ! $this->locationAccess->isOwner($tenant, $request->user())) {
                    $query->whereExists(function ($subquery) use ($tenant, $request): void {
                        $subquery->selectRaw('1')->from('user_branch_access')
                            ->whereColumn('user_branch_access.branch_id', 'branches.id')
                            ->where('tenant_id', $tenant->id)
                            ->where('user_id', $request->user()->id);
                    });
                }
            })
            ->when(! $tenant instanceof Tenant, fn ($query) => $query->whereHas(
                'company',
                fn ($company) => $company->whereNull('tenant_id'),
            ))
            ->with(['createdBy:id,name', 'updatedBy:id,name'])
            ->withCount('warehouses')
            ->when(is_string($search) && trim($search) !== '', function ($query) use ($search): void {
                $search = '%'.Str::lower(trim($search)).'%';
                $query->where(function ($query) use ($search): void {
                    $query->whereRaw('LOWER(branch_code) LIKE ?', [$search])
                        ->orWhereRaw('LOWER(branch_name) LIKE ?', [$search])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$search]);
                });
            })
            ->when(in_array($request->input('status'), ['active', 'inactive'], true), function ($query) use ($request): void {
                $query->where('is_active', $request->input('status') === 'active');
            })
            ->when(is_string($type) && array_key_exists($type, Branch::TYPES), function ($query) use ($type): void {
                $query->where('branch_type', $type);
            })
            ->orderBy('branch_code')
            ->paginate(15)
            ->withQueryString();

        return view('branches.index', [
            'branches' => $branches,
            'types' => Branch::TYPES,
        ]);
    }

    public function create(): View|RedirectResponse
    {
        $tenant = request()->attributes->get('tenant');
        $companyQuery = Company::query();
        if ($tenant instanceof Tenant) {
            $companyQuery->where('tenant_id', $tenant->id);
        } else {
            $companyQuery->whereNull('tenant_id');
        }
        if (! $companyQuery->exists()) {
            return redirect()->route('company.edit')
                ->with('error', 'Create the company profile before adding branches.');
        }

        return view('branches.create', [
            'branch' => new Branch,
            'types' => Branch::TYPES,
        ]);
    }

    public function store(BranchRequest $request): RedirectResponse
    {
        $tenant = $request->attributes->get('tenant');
        $companyQuery = Company::query();
        if ($tenant instanceof Tenant) {
            $companyQuery->where('tenant_id', $tenant->id);
        } else {
            $companyQuery->whereNull('tenant_id');
        }
        $company = $companyQuery->first();

        if (! $company) {
            return redirect()->route('company.edit')
                ->with('error', 'Create the company profile before adding branches.');
        }

        $branch = new Branch($request->validated());
        $branch->company()->associate($company);
        $branch->created_by = $request->user()->id;
        $branch->updated_by = $request->user()->id;
        $branch->save();

        return redirect()->route('branches.show', $branch)->with('status', 'Branch created.');
    }

    public function show(Branch $branch): View
    {
        return view('branches.show', [
            'branch' => $branch->load(['createdBy:id,name', 'updatedBy:id,name', 'warehouses']),
        ]);
    }

    public function edit(Branch $branch): View
    {
        return view('branches.edit', [
            'branch' => $branch,
            'types' => Branch::TYPES,
        ]);
    }

    public function update(BranchRequest $request, Branch $branch): RedirectResponse
    {
        $branch->fill($request->validated());
        $branch->updated_by = $request->user()->id;
        $branch->save();

        return redirect()->route('branches.show', $branch)->with('status', 'Branch updated.');
    }

    public function destroy(Branch $branch): RedirectResponse
    {
        if ($branch->warehouses()->exists()) {
            return redirect()->route('branches.index')
                ->with('error', 'This branch has warehouses and cannot be deleted. Deactivate it instead.');
        }

        $branch->delete();

        return redirect()->route('branches.index')->with('status', 'Branch deleted.');
    }
}
