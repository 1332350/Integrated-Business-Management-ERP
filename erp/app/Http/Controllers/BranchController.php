<?php

namespace App\Http\Controllers;

use App\Http\Requests\BranchRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Tenant;
use App\Models\UserAccessPolicy;
use App\Services\AuditService;
use App\Services\LocationAccessService;
use App\Services\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function __construct(
        private readonly LocationAccessService $locationAccess,
        private readonly PermissionService $permissions,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->input('search');
        $type = $request->input('type');

        $tenant = $request->attributes->get('tenant');
        $branches = Branch::query()
            ->when($tenant instanceof Tenant, function ($query) use ($tenant, $request): void {
                $query->whereHas('company', fn ($company) => $company->where('tenant_id', $tenant->id));
                $activeBranchId=(int)$request->session()->get('active_branch_id');
                if ($activeBranchId > 0) {
                    $query->whereKey($activeBranchId);
                }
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
            'canCreate' => $tenant instanceof Tenant
                ? $this->permissions->allows($request->user(), $tenant, 'branches.create')
                : false,
            'canEdit' => $tenant instanceof Tenant
                ? $this->permissions->allows($request->user(), $tenant, 'branches.edit')
                : false,
            'canDelete' => $tenant instanceof Tenant
                ? $this->permissions->allows($request->user(), $tenant, 'branches.delete')
                : false,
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

    public function store(BranchRequest $request, AuditService $audit): RedirectResponse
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
        $branch->tenant_id = $tenant instanceof Tenant ? $tenant->id : null;
        $branch->created_by = $request->user()->id;
        $branch->updated_by = $request->user()->id;
        if ($branch->branch_type === 'head_office') {
            abort(409, 'Create the Head Office through the Company onboarding flow.');
        }
        $branch->save();
        $audit->record(
            $tenant instanceof Tenant ? $tenant : null,
            $request->user(),
            'company.branch.created',
            'branches',
            $branch,
            null,
            ['branch_code' => $branch->branch_code, 'branch_name' => $branch->branch_name, 'branch_type' => $branch->branch_type],
        );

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

    public function update(BranchRequest $request, Branch $branch, AuditService $audit): RedirectResponse
    {
        $tenant = $request->attributes->get('tenant');
        $validated = $request->validated();
        $oldStatus = (bool) $branch->is_active;
        if ($branch->branch_type === 'head_office' && ($validated['branch_type'] ?? 'head_office') !== 'head_office') {
            abort(409, 'The Head Office cannot be converted into a regular branch.');
        }
        if (($validated['branch_type'] ?? null) === 'head_office' && $branch->branch_type !== 'head_office') {
            abort(409, 'The Head Office must be created through the Company onboarding flow.');
        }
        $oldValues = $branch->only(['branch_code', 'branch_name', 'branch_type', 'address', 'contact_number', 'email', 'branch_manager', 'opening_date', 'is_active']);
        $branch->fill($validated);
        $branch->updated_by = $request->user()->id;
        $branch->save();
        if ($oldStatus !== (bool) $branch->is_active) {
            $audit->record(
                $tenant instanceof Tenant ? $tenant : null,
                $request->user(),
                'company.branch.status_changed',
                'branches',
                $branch,
                ['is_active' => $oldStatus],
                ['is_active' => (bool) $branch->is_active],
            );
        }
        $audit->record(
            $tenant instanceof Tenant ? $tenant : null,
            $request->user(),
            'company.branch.updated',
            'branches',
            $branch,
            $oldValues,
            $branch->only(array_keys($oldValues)),
        );

        return redirect()->route('branches.show', $branch)->with('status', 'Branch updated.');
    }

    public function destroy(Branch $branch, Request $request, AuditService $audit): RedirectResponse
    {
        if ($branch->branch_type === 'head_office') {
            return redirect()->route('branches.index')
                ->with('error', 'The Head Office cannot be deleted.');
        }
        if ($branch->warehouses()->exists()) {
            return redirect()->route('branches.index')
                ->with('error', 'This branch has warehouses and cannot be deleted. Deactivate it instead.');
        }

        $tenant = $request->attributes->get('tenant');
        $oldValues = $branch->only(['branch_code', 'branch_name', 'branch_type', 'is_active']);
        $branch->delete();
        $audit->record(
            $tenant instanceof Tenant ? $tenant : null,
            $request->user(),
            'company.branch.deleted',
            'branches',
            null,
            $oldValues,
            null,
        );

        return redirect()->route('branches.index')->with('status', 'Branch deleted.');
    }

    public function setStatus(Branch $branch, Request $request, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);
        $tenant = $request->attributes->get('tenant');
        $tenantId = $tenant instanceof Tenant ? $tenant : null;

        $oldStatus = (bool) $branch->is_active;
        $branch->is_active = $request->boolean('is_active');
        $branch->updated_by = $request->user()->id;
        $branch->save();

        if ($oldStatus !== (bool) $branch->is_active) {
            $audit->record(
                $tenantId,
                $request->user(),
                'company.branch.status_changed',
                'branches',
                $branch,
                ['is_active' => $oldStatus],
                ['is_active' => (bool) $branch->is_active],
            );
        }

        return back()->with('status', $branch->is_active ? 'Branch activated.' : 'Branch deactivated.');
    }
}
