<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserInvitation;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\TenantOnboardingService;
use App\Services\UserInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class PlatformTenantController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureSuperAdmin($request);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));

        $tenants = Tenant::query()
            ->withCount('companies')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $term = '%'.mb_strtolower($search).'%';
                $query->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(slug) LIKE ?', [$term]);
            }))
            ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('platform.tenants.index', compact('tenants'));
    }

    public function create(Request $request): View
    {
        $this->ensureSuperAdmin($request);

        return view('platform.tenants.create');
    }

    public function store(Request $request, AuditService $audit): RedirectResponse
    {
        $actor = $this->ensureSuperAdmin($request);
        if (is_string($request->input('code'))) {
            $request->merge(['code' => strtolower(trim($request->input('code')))]);
        }
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'code' => ['required', 'string', 'max:160', 'alpha_dash:ascii', 'unique:tenants,slug'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
        ]);

        $tenant = DB::transaction(function () use ($validated, $actor, $audit): Tenant {
            $tenant = new Tenant;
            $tenant->name = trim($validated['name']);
            $tenant->slug = strtolower(trim($validated['code']));
            $tenant->status = 'active';
            $tenant->settings = array_filter([
                'contact_email' => isset($validated['contact_email']) ? mb_strtolower(trim($validated['contact_email'])) : null,
                'contact_phone' => isset($validated['contact_phone']) ? trim($validated['contact_phone']) : null,
            ], fn ($value) => $value !== null && $value !== '');
            $tenant->created_by = $actor->id;
            $tenant->save();

            $audit->record(null, $actor, 'tenant.created', 'platform_tenants', $tenant, null, [
                'name' => $tenant->name,
                'code' => $tenant->slug,
                'status' => $tenant->status,
            ]);

            return $tenant;
        });

        return redirect()->route('platform.tenants.show', $tenant)
            ->with('status', 'Customer tenant created. Add its first Company Profile to continue onboarding.');
    }

    public function show(Request $request, int $tenant): View
    {
        $this->ensureSuperAdmin($request);
        $tenant = Tenant::query()->with([
            'companies' => fn ($query) => $query->orderBy('company_code'),
            'companies.branches' => fn ($query) => $query->orderByRaw("CASE WHEN branch_type = 'head_office' THEN 0 ELSE 1 END")->orderBy('branch_code'),
            'companies.branches.warehouses' => fn ($query) => $query->orderBy('warehouse_code'),
        ])->findOrFail($tenant);
        $ownerRole = $tenant->roles()->where('is_owner_role', true)->first();
        $activeOwner = $ownerRole
            ? DB::table('user_roles')
                ->join('tenant_memberships', function ($join): void {
                    $join->on('tenant_memberships.tenant_id', '=', 'user_roles.tenant_id')
                        ->on('tenant_memberships.user_id', '=', 'user_roles.user_id');
                })
                ->join('users', 'users.id', '=', 'user_roles.user_id')
                ->where('user_roles.tenant_id', $tenant->id)
                ->where('user_roles.role_id', $ownerRole->id)
                ->where('tenant_memberships.status', 'active')
                ->where(fn ($query) => $query->whereNull('tenant_memberships.expires_at')->orWhere('tenant_memberships.expires_at', '>', now()))
                ->where(fn ($query) => $query->whereNull('tenant_memberships.account_expires_at')->orWhere('tenant_memberships.account_expires_at', '>', now()))
                ->first(['users.name', 'users.email'])
            : null;
        $ownerInvitation = UserInvitation::query()
            ->where('tenant_id', $tenant->id)
            ->whereHas('roles', fn ($query) => $query->where('roles.is_owner_role', true))
            ->with('user')
            ->latest()
            ->first();
        $company = $tenant->companies->first();
        $headOfficeExists = $company?->headOffice()->exists() ?? false;
        $ownerInvitationIsUsable = $ownerInvitation
            && ($ownerInvitation->accepted_at !== null
                || (! $ownerInvitation->revoked_at && $ownerInvitation->expires_at->isFuture()));
        $ownerSetupExists = $activeOwner !== null || $ownerInvitationIsUsable;
        $onboardingSteps = [
            'Tenant details' => true,
            'Company profile' => $company !== null,
            'Head Office' => $headOfficeExists,
            'Company Owner account' => $ownerSetupExists,
            'Review and complete' => $activeOwner !== null,
        ];

        return view('platform.tenants.show', compact(
            'tenant',
            'company',
            'activeOwner',
            'ownerInvitation',
            'onboardingSteps',
        ));
    }

    public function storeHeadOffice(Request $request, int $tenant, int $company, AuditService $audit): RedirectResponse
    {
        $actor = $this->ensureSuperAdmin($request);
        $tenant = Tenant::query()->findOrFail($tenant);
        $this->normalizeBranchCode($request);
        $validated = $this->validateBranch($request);

        $branch = DB::transaction(function () use ($tenant, $company, $validated, $actor, $audit): Branch {
            $company = Company::query()
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->findOrFail($company);
            abort_if($company->branches()->where('branch_type', 'head_office')->exists(), 409, 'A Head Office already exists for this company.');

            $branch = new Branch($validated);
            $branch->branch_type = 'head_office';
            $branch->company()->associate($company);
            if (Schema::hasColumn('branches', 'tenant_id')) {
                $branch->tenant_id = $tenant->id;
            }
            $branch->created_by = $actor->id;
            $branch->updated_by = $actor->id;
            $branch->save();

            $audit->record(null, $actor, 'company.head_office.created', 'platform_tenants', $branch, null, [
                'tenant_id' => $tenant->id,
                'company_id' => $company->id,
                'branch_code' => $branch->branch_code,
                'branch_name' => $branch->branch_name,
            ]);

            return $branch;
        });

        return redirect()->route('platform.tenants.show', $tenant)->with('status', "Head Office {$branch->branch_name} created.");
    }

    public function storeBranch(Request $request, int $tenant, int $company, AuditService $audit): RedirectResponse
    {
        $actor = $this->ensureSuperAdmin($request);
        $tenant = Tenant::query()->findOrFail($tenant);
        $companyRecord = $tenant->companies()->findOrFail($company);
        abort_unless($companyRecord->branches()->where('branch_type', 'head_office')->exists(), 409, 'Create the Head Office before adding branches.');
        $this->normalizeBranchCode($request);
        $validated = $this->validateBranch($request, true);

        $branch = DB::transaction(function () use ($tenant, $companyRecord, $validated, $actor, $audit): Branch {
            $companyRecord = Company::query()
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->findOrFail($companyRecord->id);
            abort_unless($companyRecord->branches()->where('branch_type', 'head_office')->exists(), 409, 'Create the Head Office before adding branches.');

            $branch = new Branch($validated);
            $branch->company()->associate($companyRecord);
            if (Schema::hasColumn('branches', 'tenant_id')) {
                $branch->tenant_id = $tenant->id;
            }
            $branch->created_by = $actor->id;
            $branch->updated_by = $actor->id;
            $branch->save();

            $audit->record(null, $actor, 'company.branch.created', 'platform_tenants', $branch, null, [
                'tenant_id' => $tenant->id,
                'company_id' => $companyRecord->id,
                'branch_code' => $branch->branch_code,
                'branch_name' => $branch->branch_name,
                'branch_type' => $branch->branch_type,
            ]);

            return $branch;
        });

        return redirect()->route('platform.tenants.show', $tenant)->with('status', "Branch {$branch->branch_name} created.");
    }

    public function storeWarehouse(Request $request, int $tenant, int $company, int $branch, AuditService $audit): RedirectResponse
    {
        $actor = $this->ensureSuperAdmin($request);
        $tenant = Tenant::query()->findOrFail($tenant);
        $companyRecord = $tenant->companies()->findOrFail($company);
        $branchRecord = $companyRecord->branches()->findOrFail($branch);
        $this->normalizeWarehouseCode($request);
        $validated = $request->validate([
            'warehouse_code' => [
                'required',
                'string',
                'max:24',
                'alpha_dash:ascii',
                Rule::unique('warehouses', 'warehouse_code')->where(
                    function ($query) use ($tenant): void {
                        if (Schema::hasColumn('warehouses', 'tenant_id')) {
                            $query->where('tenant_id', $tenant->id);

                            return;
                        }

                        $branchIds = DB::table('branches')
                            ->join('companies', 'companies.id', '=', 'branches.company_id')
                            ->where('companies.tenant_id', $tenant->id)
                            ->select('branches.id');
                        $query->whereIn('branch_id', $branchIds);
                    },
                ),
            ],
            'warehouse_name' => ['required', 'string', 'max:160'],
            'warehouse_type' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:5000'],
            'warehouse_manager' => ['nullable', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $warehouse = DB::transaction(function () use ($tenant, $companyRecord, $branchRecord, $validated, $actor, $audit): Warehouse {
            $companyRecord = Company::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($companyRecord->id);
            $branchRecord = $companyRecord->branches()->findOrFail($branchRecord->id);
            $warehouse = new Warehouse([
                ...$validated,
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);
            $warehouse->branch()->associate($branchRecord);
            if (Schema::hasColumn('warehouses', 'tenant_id')) {
                $warehouse->tenant_id = $tenant->id;
            }
            $warehouse->save();

            $audit->record(null, $actor, 'branch.warehouse.created', 'platform_tenants', $warehouse, null, [
                'tenant_id' => $tenant->id,
                'company_id' => $companyRecord->id,
                'branch_id' => $branchRecord->id,
                'warehouse_code' => $warehouse->warehouse_code,
                'warehouse_name' => $warehouse->warehouse_name,
            ]);

            return $warehouse;
        });

        return redirect()->route('platform.tenants.show', $tenant)->with('status', "Warehouse {$warehouse->warehouse_name} created under {$branchRecord->branch_name}.");
    }

    public function setStatus(Request $request, int $tenant, AuditService $audit): RedirectResponse
    {
        $actor = $this->ensureSuperAdmin($request);
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);

        $tenant = DB::transaction(function () use ($tenant, $validated, $actor, $audit): Tenant {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant);
            $oldStatus = $tenant->status;
            if ($oldStatus !== $validated['status']) {
                $tenant->status = $validated['status'];
                $tenant->save();
                $audit->record(null, $actor, 'tenant.status_changed', 'platform_tenants', $tenant, [
                    'status' => $oldStatus,
                ], [
                    'status' => $tenant->status,
                ]);
            }

            return $tenant;
        });

        return redirect()->route('platform.tenants.show', $tenant)->with('status', 'Tenant status updated.');
    }

    public function setCompanyStatus(Request $request, int $tenant, int $company, AuditService $audit): RedirectResponse
    {
        $actor = $this->ensureSuperAdmin($request);
        $tenant = Tenant::query()->findOrFail($tenant);
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $company = DB::transaction(function () use ($tenant, $company, $validated, $actor, $audit): Company {
            $company = Company::query()
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->findOrFail($company);
            $oldStatus = $company->is_active;
            $company->is_active = (bool) $validated['is_active'];
            $company->save();
            if ($oldStatus !== $company->is_active) {
                $audit->record(null, $actor, 'tenant.company.status_changed', 'platform_tenants', $company, [
                    'is_active' => $oldStatus,
                ], [
                    'is_active' => $company->is_active,
                ]);
            }

            return $company;
        });

        return redirect()->route('platform.tenants.show', $tenant)
            ->with('status', 'Company status updated.');
    }

    public function storeCompany(Request $request, int $tenant, AuditService $audit): RedirectResponse
    {
        $actor = $this->ensureSuperAdmin($request);
        $tenant = Tenant::query()->findOrFail($tenant);
        if (is_string($request->input('company_code'))) {
            $request->merge(['company_code' => strtoupper(trim($request->input('company_code')))]);
        }
        if (is_string($request->input('currency_code'))) {
            $request->merge(['currency_code' => strtoupper(trim($request->input('currency_code')))]);
        }

        $validated = $request->validate([
            'company_code' => [
                'required',
                'string',
                'max:24',
                'alpha_dash:ascii',
                Rule::unique('companies', 'company_code')->where(
                    fn ($query) => $query->where('tenant_id', $tenant->id),
                ),
            ],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'vat_registration_number' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:5000'],
            'website' => ['nullable', 'url', 'max:255'],
            'currency_code' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->storePublicly('company-logos', 'public');
            if (! is_string($logoPath)) {
                throw new RuntimeException('The company logo could not be stored.');
            }
            $validated['logo_path'] = $logoPath;
        }
        unset($validated['logo']);
        $validated['company_code'] = strtoupper(trim($validated['company_code']));
        if (isset($validated['currency_code'])) {
            $validated['currency_code'] = strtoupper($validated['currency_code']);
        }

        $company = DB::transaction(function () use ($tenant, $validated, $actor, $audit): Company {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            $company = new Company($validated);
            $company->tenant()->associate($tenant);
            $company->save();

            $audit->record(null, $actor, 'tenant.company_created', 'platform_tenants', $company, null, [
                'tenant_id' => $tenant->id,
                'company_code' => $company->company_code,
                'name' => $company->name,
                'logo_set' => $company->logo_path !== null,
            ]);

            return $company;
        });

        return redirect()->route('platform.tenants.show', $tenant)
            ->with('status', "Company profile {$company->company_code} created for this tenant.");
    }

    public function inviteInitialOwner(
        Request $request,
        int $tenant,
        TenantOnboardingService $onboarding,
    ): RedirectResponse {
        $actor = $this->ensureSuperAdmin($request);
        $tenant = Tenant::query()->findOrFail($tenant);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255'],
        ]);
        $name = trim($validated['name']);
        $nameParts = preg_split('/\s+/u', $name, 2) ?: [$name];

        $invitation = $onboarding->inviteInitialOwner($tenant, $actor, [
            'first_name' => $nameParts[0],
            'last_name' => $nameParts[1] ?? '',
            'display_name' => $name,
            'email' => mb_strtolower(trim($validated['email'])),
        ]);

        return redirect()->route('platform.tenants.show', $tenant)
            ->with('status', "Company Owner invitation created for {$invitation->email}. Copy and share the one-time link.")
            ->with('owner_invitation_url', $invitation->invitationUrlForCreation)
            ->with('owner_invitation_expires_at', $invitation->expires_at->toIso8601String());
    }

    public function revokeInitialOwner(
        Request $request,
        int $tenant,
        int $invitation,
        UserInvitationService $invitations,
    ): RedirectResponse {
        $actor = $this->ensureSuperAdmin($request);
        $tenant = Tenant::query()->findOrFail($tenant);
        $record = UserInvitation::query()
            ->where('tenant_id', $tenant->id)
            ->whereHas('roles', fn ($query) => $query->where('roles.is_owner_role', true))
            ->findOrFail($invitation);

        $invitations->revokeOwnerInvitation($tenant, $actor, $record);

        return redirect()->route('platform.tenants.show', $tenant)
            ->with('status', 'Company Owner invitation revoked.');
    }

    private function ensureSuperAdmin(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $isPlatformSuperAdmin = $user->platformRoles()
            ->where('platform_roles.code', 'platform-super-admin')
            ->where('platform_roles.is_active', true)
            ->exists();
        abort_unless($isPlatformSuperAdmin, 403);

        return $user;
    }

    private function normalizeBranchCode(Request $request): void
    {
        if (is_string($request->input('branch_code'))) {
            $request->merge(['branch_code' => strtoupper(trim($request->input('branch_code')))]);
        }
    }

    private function normalizeWarehouseCode(Request $request): void
    {
        if (is_string($request->input('warehouse_code'))) {
            $request->merge(['warehouse_code' => strtoupper(trim($request->input('warehouse_code')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBranch(Request $request, bool $ordinaryBranch = false): array
    {
        $tenantId = (int) $request->route('tenant');
        $rules = [
            'branch_code' => [
                'required',
                'string',
                'max:24',
                'alpha_dash:ascii',
                Rule::unique('branches', 'branch_code')->where(
                    function ($query) use ($tenantId): void {
                        if (Schema::hasColumn('branches', 'tenant_id')) {
                            $query->where('tenant_id', $tenantId);

                            return;
                        }

                        $companyIds = DB::table('companies')
                            ->where('tenant_id', $tenantId)
                            ->select('id');
                        $query->whereIn('company_id', $companyIds);
                    },
                ),
            ],
            'branch_name' => ['required', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:5000'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'branch_manager' => ['nullable', 'string', 'max:160'],
            'opening_date' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ];
        if ($ordinaryBranch) {
            $ordinaryTypes = array_values(array_diff(array_keys(Branch::TYPES), ['head_office']));
            $rules['branch_type'] = ['required', Rule::in($ordinaryTypes)];
        }

        $validated = $request->validate($rules);
        $validated['is_active'] = (bool) ($validated['is_active'] ?? true);

        return $validated;
    }
}
