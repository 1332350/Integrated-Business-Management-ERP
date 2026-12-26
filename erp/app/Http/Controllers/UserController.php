<?php

namespace App\Http\Controllers;

use App\Http\Requests\InviteUserRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Warehouse;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\UserInvitation;
use App\Models\UserSecuritySetting;
use App\Models\UserAccessPolicy;
use App\Models\UserBranchAccess;
use App\Models\UserWarehouseAccess;
use App\Services\PermissionService;
use App\Services\RoleService;
use App\Services\UserInvitationService;
use App\Services\UserManagementService;
use App\Services\LocationAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly UserInvitationService $invitations,
        private readonly UserManagementService $users,
        private readonly RoleService $roles,
        private readonly LocationAccessService $locations,
    ) {}

    public function dashboard(Request $request): View
    {
        $tenant = $this->tenant($request);
        $memberships = TenantMembership::query()->where('tenant_id', $tenant->id);
        $branches = Branch::query()->whereHas('company', fn ($query) => $query->where('tenant_id', $tenant->id))
            ->orderBy('branch_name')->get(['id', 'branch_name', 'branch_code']);
        $usersByBranch = $branches->map(function (Branch $branch) use ($tenant): array {
            $count = TenantMembership::query()->where('tenant_id', $tenant->id)->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($query) => $query->whereNull('account_expires_at')->orWhere('account_expires_at', '>', now()))
                ->where(function ($query) use ($tenant, $branch): void {
                    $query->whereExists(fn ($subquery) => $subquery->selectRaw('1')->from('user_access_policies')
                        ->whereColumn('user_access_policies.user_id', 'tenant_memberships.user_id')
                        ->whereColumn('user_access_policies.tenant_id', 'tenant_memberships.tenant_id')
                        ->where('user_access_policies.all_branches', true))
                        ->orWhereExists(fn ($subquery) => $subquery->selectRaw('1')->from('user_branch_access')
                            ->whereColumn('user_branch_access.user_id', 'tenant_memberships.user_id')
                            ->whereColumn('user_branch_access.tenant_id', 'tenant_memberships.tenant_id')
                            ->where('user_branch_access.branch_id', $branch->id));
                })->count();

            return ['branch' => $branch, 'users_count' => $count];
        });

        return view('users.dashboard', [
            'stats' => [
                'total' => (clone $memberships)->whereIn('status', ['active', 'inactive', 'suspended'])->count(),
                'active' => (clone $memberships)->where('status', 'active')
                    ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->where(fn ($query) => $query->whereNull('account_expires_at')->orWhere('account_expires_at', '>', now()))
                    ->count(),
                'inactive' => (clone $memberships)->where('status', 'inactive')->count(),
                'suspended' => (clone $memberships)->where('status', 'suspended')->count(),
                'pending' => UserInvitation::query()->where('tenant_id', $tenant->id)
                    ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count(),
                'locked' => UserSecuritySetting::query()
                    ->where(fn ($query) => $query->where('is_manually_locked', true)->orWhere('locked_until', '>', now()))
                    ->whereHas('user.tenantMemberships', fn (Builder $query) => $query->where('tenant_id', $tenant->id))
                    ->count(),
            ],
            'roles' => $tenant->roles()->withCount('users')->orderByDesc('users_count')->orderBy('name')->limit(8)->get(),
            'usersByBranch' => $usersByBranch,
            'recentActivities' => AuditLog::query()->where('tenant_id', $tenant->id)
                ->where('module', 'users')->with(['actor', 'targetUser'])->latest('occurred_at')->limit(8)->get(),
            'canCreateUsers' => $this->permissions->allows($request->user(), $tenant, 'users.create'),
            'canManageSecurity' => $this->permissions->allows($request->user(), $tenant, 'users.suspend'),
        ]);
    }

    public function index(Request $request): View
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'role_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'department' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:active,inactive,suspended,invited,locked'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'sort' => ['nullable', 'in:name,email,created_at'],
            'direction' => ['nullable', 'in:asc,desc'],
        ]);
        $tenant = $this->tenant($request);
        $search = $request->string('search')->trim()->toString();
        $roleId = $request->integer('role_id') ?: null;
        $branchId = $request->integer('branch_id') ?: null;
        $department = $request->string('department')->trim()->toString();
        $status = $request->string('status')->trim()->toString();
        $dateFrom = $request->date('date_from');
        $dateTo = $request->date('date_to');
        $sort = $request->string('sort')->toString();
        $direction = $request->string('direction')->lower()->toString() === 'asc' ? 'asc' : 'desc';
        $sortColumn = match ($sort) {
            'name' => 'users.name',
            'email' => 'users.email',
            'created_at' => 'users.created_at',
            default => 'users.name',
        };

        $users = User::query()
            ->whereHas('tenantMemberships', fn (Builder $query) => $query->where('tenant_id', $tenant->id))
            ->with([
                'profile',
                'tenantProfiles' => fn ($query) => $query->where('tenant_id', $tenant->id),
                'tenantMemberships' => fn ($query) => $query->where('tenant_id', $tenant->id),
                'loginHistories' => fn ($query) => $query->where('tenant_id', $tenant->id)->latest('occurred_at')->limit(1),
                'securitySettings',
                'branchAccess' => fn ($query) => $query->where('tenant_id', $tenant->id)->with('branch'),
                'accessPolicies' => fn ($query) => $query->where('tenant_id', $tenant->id),
            ])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('users.name', 'like', '%'.$search.'%')
                    ->orWhere('users.email', 'like', '%'.$search.'%')
                    ->orWhereHas('profile', fn (Builder $profile) => $profile->where('mobile_number', 'like', '%'.$search.'%'))
                    ->orWhereHas('tenantProfiles', fn (Builder $profile) => $profile
                        ->where('tenant_id', $tenant->id)
                        ->where('employee_code', 'like', '%'.$search.'%'));
            }))
            ->when($roleId, fn (Builder $query) => $query->whereExists(function ($subquery) use ($tenant, $roleId): void {
                $subquery->selectRaw('1')->from('user_roles')
                    ->whereColumn('user_roles.user_id', 'users.id')
                    ->where('user_roles.tenant_id', $tenant->id)
                    ->where('user_roles.role_id', $roleId);
            }))
            ->when($branchId, fn (Builder $query) => $query->where(function (Builder $query) use ($tenant, $branchId): void {
                $query->whereExists(fn ($subquery) => $subquery->selectRaw('1')->from('user_access_policies')
                    ->whereColumn('user_access_policies.user_id', 'users.id')
                    ->where('user_access_policies.tenant_id', $tenant->id)
                    ->where('user_access_policies.all_branches', true))
                    ->orWhereExists(fn ($subquery) => $subquery->selectRaw('1')->from('user_branch_access')
                        ->join('branches', 'branches.id', '=', 'user_branch_access.branch_id')
                        ->join('companies', 'companies.id', '=', 'branches.company_id')
                        ->whereColumn('user_branch_access.user_id', 'users.id')
                        ->where('user_branch_access.tenant_id', $tenant->id)
                        ->where('user_branch_access.branch_id', $branchId)
                        ->where('companies.tenant_id', $tenant->id));
            }))
            ->when($department !== '', fn (Builder $query) => $query->whereExists(function ($subquery) use ($tenant, $department): void {
                $subquery->selectRaw('1')->from('tenant_user_profiles')
                    ->whereColumn('tenant_user_profiles.user_id', 'users.id')
                    ->where('tenant_user_profiles.tenant_id', $tenant->id)
                    ->where('tenant_user_profiles.department', $department);
            }))
            ->when($status === 'locked', fn (Builder $query) => $query->whereHas('securitySettings', fn (Builder $settings) => $settings
                ->where('is_manually_locked', true)->orWhere('locked_until', '>', now())))
            ->when(in_array($status, ['active', 'inactive', 'suspended', 'invited'], true), fn (Builder $query) => $query->whereHas(
                'tenantMemberships',
                fn (Builder $membership) => $membership->where('tenant_id', $tenant->id)->where('status', $status),
            ))
            ->when($dateFrom, fn (Builder $query) => $query->whereDate('users.created_at', '>=', $dateFrom))
            ->when($dateTo, fn (Builder $query) => $query->whereDate('users.created_at', '<=', $dateTo))
            ->orderBy($sortColumn, $direction)
            ->paginate(15)
            ->withQueryString();

        $roleNames = DB::table('user_roles')
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_roles.role_id')
                    ->on('roles.tenant_id', '=', 'user_roles.tenant_id');
            })
            ->where('user_roles.tenant_id', $tenant->id)
            ->whereIn('user_roles.user_id', $users->getCollection()->modelKeys())
            ->get(['user_roles.user_id', 'roles.name'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('name')->all());
        $users->getCollection()->each(function (User $user) use ($roleNames): void {
            $user->setAttribute('tenant_role_names', $roleNames->get($user->id, []));
            $policy = $user->accessPolicies->first();
            $branchNames = $policy?->all_branches
                ? ['All active branches']
                : $user->branchAccess->map(fn ($access) => $access->branch?->branch_name)->filter()->values()->all();
            $user->setAttribute('branch_access_names', $branchNames);
        });

        return view('users.index', [
            'users' => $users,
            'roles' => $tenant->roles()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::query()->whereHas('company', fn ($query) => $query->where('tenant_id', $tenant->id))
                ->orderBy('branch_name')->get(['id', 'branch_name', 'branch_code']),
            'departments' => DB::table('tenant_user_profiles')->where('tenant_id', $tenant->id)
                ->whereNotNull('department')->distinct()->orderBy('department')->pluck('department'),
            'canCreateUsers' => $this->permissions->allows($request->user(), $tenant, 'users.create'),
            'canEdit' => $this->permissions->allows($request->user(), $tenant, 'users.edit'),
            'canActivate' => $this->permissions->allows($request->user(), $tenant, 'users.activate'),
            'canDeactivate' => $this->permissions->allows($request->user(), $tenant, 'users.deactivate'),
            'canSuspend' => $this->permissions->allows($request->user(), $tenant, 'users.suspend'),
            'canResetPassword' => $this->permissions->allows($request->user(), $tenant, 'users.reset_password'),
            'canViewActivity' => $this->permissions->allows($request->user(), $tenant, 'users.view_activity'),
            'canManageBranches' => $this->permissions->allows($request->user(), $tenant, 'branches.manage_access'),
            'canManageWarehouses' => $this->permissions->allows($request->user(), $tenant, 'warehouses.manage_access'),
        ]);
    }

    public function create(Request $request): View
    {
        $tenant = $this->tenant($request);
        $roles = $tenant->roles()->where('is_active', true)->with('permissions:id,code,name,description')->orderBy('name')->get();
        $companies = $tenant->companies()->orderBy('name')->get();
        $branches = $companies->isNotEmpty()
            ? Branch::query()->whereIn('company_id', $companies->modelKeys())->where('is_active', true)->orderBy('branch_name')->get()
            : collect();
        $warehouses = $branches->isNotEmpty()
            ? Warehouse::query()->whereIn('branch_id', $branches->modelKeys())->where('is_active', true)->orderBy('warehouse_name')->get()
            : collect();
        $canManageBranches = $this->permissions->allows($request->user(), $tenant, 'branches.manage_access');
        $canManageWarehouses = $this->permissions->allows($request->user(), $tenant, 'warehouses.manage_access');
        $modules = PermissionModule::query()
            ->where('scope', 'tenant')
            ->with(['permissions' => fn ($query) => $query
                ->where('scope', 'tenant')
                ->where('is_owner_protected', false)
                ->orderBy('code')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $delegablePermissionIds = $modules->flatMap->permissions
            ->filter(fn ($permission) => $this->permissions->allows($request->user(), $tenant, $permission->code))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return view('users.create', compact(
            'roles',
            'companies',
            'branches',
            'warehouses',
            'canManageBranches',
            'canManageWarehouses',
            'modules',
            'delegablePermissionIds',
        ));
    }

    public function store(InviteUserRequest $request): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $invitation = $this->invitations->invite($tenant, $this->user($request), $request->validated());
        $target = $invitation->user;

        $branchAccess = array_filter($request->input('branch_access', []), fn ($level) => $level === 'manage' || $level === 'read_only');
        if ($target && $branchAccess !== [] && $this->permissions->allows($this->user($request), $tenant, 'branches.manage_access')) {
            $this->locations->configureBranches(
                $tenant,
                $this->user($request),
                $target,
                $branchAccess,
                $request->boolean('all_branches'),
                $request->boolean('all_branches_read_only'),
                $request->filled('default_branch_id') ? (int) $request->input('default_branch_id') : null,
                'Applied during user invitation.',
            );
        }

        $warehouseAccess = array_filter($request->input('warehouse_access', []), fn ($level) => $level === 'manage' || $level === 'read_only');
        if ($target && $warehouseAccess !== [] && $this->permissions->allows($this->user($request), $tenant, 'warehouses.manage_access')) {
            $this->locations->configureWarehouses(
                $tenant,
                $this->user($request),
                $target,
                $warehouseAccess,
                $request->boolean('all_warehouses'),
                $request->boolean('all_warehouses_read_only'),
                $request->filled('default_warehouse_id') ? (int) $request->input('default_warehouse_id') : null,
                'Applied during user invitation.',
            );
        }

        return redirect()->route('users.invitations.index')
            ->with('status', "One-time invitation link created for {$invitation->email}. Copy and share it manually.")
            ->with('invitation_url', $invitation->invitationUrlForCreation)
            ->with('invitation_expires_at', $invitation->expires_at->toIso8601String());
    }

    public function show(Request $request, int $user): View
    {
        $tenant = $this->tenant($request);
        $target = $this->findUser($tenant, $user)->load([
            'profile',
            'tenantProfiles' => fn ($query) => $query->where('tenant_id', $tenant->id),
            'tenantMemberships' => fn ($query) => $query->where('tenant_id', $tenant->id),
            'loginHistories' => fn ($query) => $query->where('tenant_id', $tenant->id)->latest('occurred_at')->limit(10),
            'securitySettings',
        ]);
        $roleNames = $target->rolesForTenant($tenant)->orderBy('name')->pluck('roles.name');

        return view('users.show', [
            'target' => $target,
            'tenant' => $tenant,
            'roleNames' => $roleNames,
            'effectivePermissions' => $this->permissions->effectiveCodes($target, $tenant),
            'activities' => AuditLog::query()->where('tenant_id', $tenant->id)
                ->where('target_user_id', $target->id)->with('actor')->latest('occurred_at')->limit(20)->get(),
            'canEdit' => $this->permissions->allows($request->user(), $tenant, 'users.edit'),
            'canResetPassword' => $this->permissions->allows($request->user(), $tenant, 'users.reset_password'),
            'canManageSecurity' => $this->permissions->allows($request->user(), $tenant, 'users.suspend'),
            'canActivate' => $this->permissions->allows($request->user(), $tenant, 'users.activate'),
            'canDeactivate' => $this->permissions->allows($request->user(), $tenant, 'users.deactivate'),
            'canViewActivity' => $this->permissions->allows($request->user(), $tenant, 'users.view_activity'),
            'canManageBranches' => $this->permissions->allows($request->user(), $tenant, 'branches.manage_access'),
            'canManageWarehouses' => $this->permissions->allows($request->user(), $tenant, 'warehouses.manage_access'),
            'accessPolicy' => UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->first(),
            'branchAccess' => UserBranchAccess::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->with('branch')->get(),
            'warehouseAccess' => UserWarehouseAccess::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->with('warehouse')->get(),
            'assignedRoleIds' => $target->rolesForTenant($tenant)->pluck('roles.id')->map(fn ($id) => (int) $id)->all(),
            'availableRoles' => $tenant->roles()->where('is_active', true)->orderBy('name')->get(),
            'canAssignRoles' => $this->permissions->allows($request->user(), $tenant, 'users.assign_roles'),
            'canViewOverrides' => $this->permissions->allows($request->user(), $tenant, 'permission_overrides.view'),
        ]);
    }

    public function edit(Request $request, int $user): View
    {
        $tenant = $this->tenant($request);
        $target = $this->findUser($tenant, $user)->load([
            'tenantProfiles' => fn ($query) => $query->where('tenant_id', $tenant->id),
            'tenantMemberships' => fn ($query) => $query->where('tenant_id', $tenant->id),
        ]);
        $accessPolicy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->first();
        $branchAccess = UserBranchAccess::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->with('branch')->get();
        $warehouseAccess = UserWarehouseAccess::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->with('warehouse')->get();
        $canManageBranches = $this->permissions->allows($request->user(), $tenant, 'branches.manage_access');
        $canManageWarehouses = $this->permissions->allows($request->user(), $tenant, 'warehouses.manage_access');

        return view('users.edit', compact(
            'target',
            'tenant',
            'accessPolicy',
            'branchAccess',
            'warehouseAccess',
            'canManageBranches',
            'canManageWarehouses',
        ));
    }

    public function update(Request $request, int $user): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $target = $this->findUser($tenant, $user);
        $validated = $request->validate([
            'employee_code' => ['nullable', 'string', 'max:80'],
            'department' => ['nullable', 'string', 'max:120'],
            'designation' => ['nullable', 'string', 'max:120'],
            'account_expires_at' => ['nullable', 'date', 'after:today'],
        ]);
        $this->users->updateProfile($tenant, $this->user($request), $target, $validated);

        return redirect()->route('users.show', $target)->with('status', 'User profile updated.');
    }

    public function changeStatus(Request $request, int $user): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive,suspended'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $tenant = $this->tenant($request);
        $this->users->changeStatus(
            $tenant,
            $this->user($request),
            $this->findUser($tenant, $user),
            $validated['status'],
            $validated['reason'] ?? null,
        );

        return back()->with('status', 'User account status updated.');
    }

    public function sendPasswordReset(Request $request, int $user): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $status = $this->users->sendPasswordReset($tenant, $this->user($request), $this->findUser($tenant, $user));

        return back()->with(
            $status === Password::RESET_LINK_SENT ? 'status' : 'error',
            __($status),
        );
    }

    public function changeLock(Request $request, int $user): RedirectResponse
    {
        $validated = $request->validate([
            'locked' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $tenant = $this->tenant($request);
        $this->users->setManualLock(
            $tenant,
            $this->user($request),
            $this->findUser($tenant, $user),
            $request->boolean('locked'),
            $validated['reason'] ?? null,
        );

        return back()->with('status', 'User security lock updated.');
    }

    public function assignRole(Request $request, int $user): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate([
            'role_id' => ['required', 'integer'],
        ]);
        $role = $tenant->roles()->findOrFail((int) $validated['role_id']);
        $this->roles->assign($tenant, $this->user($request), $this->findUser($tenant, $user), $role);

        return back()->with('status', 'Role assigned.');
    }

    public function removeRole(Request $request, int $user, int $role): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->roles->remove($tenant, $this->user($request), $this->findUser($tenant, $user), $tenant->roles()->findOrFail($role));

        return back()->with('status', 'Role removed.');
    }

    public function activity(Request $request, int $user): View
    {
        $tenant = $this->tenant($request);
        $target = $this->findUser($tenant, $user);
        $activities = AuditLog::query()->where('tenant_id', $tenant->id)
            ->where('target_user_id', $target->id)->with('actor')->latest('occurred_at')->paginate(25);

        return view('users.activity', compact('target', 'activities'));
    }

    public function loginHistory(Request $request, int $user): View
    {
        $tenant = $this->tenant($request);
        $target = $this->findUser($tenant, $user);
        $histories = $target->loginHistories()->where('tenant_id', $tenant->id)
            ->latest('occurred_at')->paginate(25);

        return view('users.login-history', compact('target', 'histories'));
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
        return User::query()->whereHas('tenantMemberships', fn (Builder $query) => $query->where('tenant_id', $tenant->id))
            ->findOrFail($user);
    }
}
