<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\PermissionModule;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\UserPermissionOverrideService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use App\Models\Branch;
use App\Models\UserBranchAccess;
use Illuminate\View\View;

class UserPermissionOverrideController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly UserPermissionOverrideService $overrides,
    ) {}

    public function edit(Request $request, int $user): View
    {
        $tenant = $this->tenant($request);
        $target = User::query()->whereHas('tenantMemberships', fn (Builder $query) => $query->where('tenant_id', $tenant->id))
            ->findOrFail($user);
        $modules = PermissionModule::query()->where('scope', 'tenant')
            ->with(['permissions' => fn ($query) => $query->where('scope', 'tenant')->orderBy('code')])
            ->orderBy('sort_order')->orderBy('name')->get();
        $rolePermissionIds = DB::table('user_roles')
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_roles.role_id')
                    ->on('roles.tenant_id', '=', 'user_roles.tenant_id');
            })
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->where('user_roles.tenant_id', $tenant->id)
            ->where('user_roles.user_id', $target->id)
            ->where('roles.is_active', true)
            ->pluck('role_permissions.permission_id')
            ->map(fn ($id) => (int) $id)->all();
        $currentOverrides = DB::table('user_permission_overrides')
            ->where('tenant_id', $tenant->id)->where('user_id', $target->id)
            ->get()->keyBy('permission_id');
        $effectiveCodes = $this->permissions->effectiveCodes($target, $tenant);
        $branches = Branch::query()
            ->where('is_active', true)
            ->whereHas('company', fn ($query) => $query->where('tenant_id', $tenant->id))
            ->orderBy('branch_name')
            ->get();
        $assignedBranchIds = DB::table('user_branch_access')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $target->id)
            ->pluck('branch_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $branchAssignments = DB::table('user_branch_permission_assignments')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $target->id)
            ->get()
            ->keyBy(fn ($row) => $row->branch_id.'-'.$row->permission_id);
        $delegablePermissionIds = $modules->flatMap->permissions
            ->filter(fn ($permission) => $this->permissions->allows($request->user(), $tenant, $permission->code))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return view('users.permission-overrides', compact(
            'tenant',
            'target',
            'modules',
            'rolePermissionIds',
            'currentOverrides',
            'effectiveCodes',
            'branches',
            'assignedBranchIds',
            'branchAssignments',
            'delegablePermissionIds',
        ));
    }

    public function update(Request $request, int $user): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $target = User::query()->whereHas('tenantMemberships', fn (Builder $query) => $query->where('tenant_id', $tenant->id))
            ->findOrFail($user);
        $validated = $request->validate([
            'overrides' => ['required', 'array'],
            'overrides.*.effect' => ['required', 'in:inherit,allow,deny'],
            'overrides.*.reason' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($validated, $tenant, $request, $target): void {
            foreach ($validated['overrides'] as $permissionId => $override) {
                if (! ctype_digit((string) $permissionId)) {
                    abort(422, 'Invalid permission selection.');
                }
                $permission = Permission::query()->where('scope', 'tenant')->findOrFail((int) $permissionId);
                $this->overrides->set(
                    $tenant,
                    $request->user(),
                    $target,
                    $permission,
                    $override['effect'],
                    $override['reason'] ?? null,
                );
            }
        });

        return back()->with('status', 'Permission overrides saved and audited.');
    }

    public function updateBranchPermissions(Request $request, int $user): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $target = User::query()->whereHas('tenantMemberships', fn (Builder $query) => $query->where('tenant_id', $tenant->id))
            ->findOrFail($user);
        $validated = $request->validate([
            'branch_permissions' => ['required', 'array'],
            'branch_permissions.*' => ['array'],
            'branch_permissions.*.*' => ['integer'],
        ]);

        DB::transaction(function () use ($validated, $tenant, $request, $target): void {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            $old = DB::table('user_branch_permission_assignments')
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->get(['branch_id', 'permission_id', 'effect'])
                ->all();

            DB::table('user_branch_permission_assignments')
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->delete();

            $rows = [];
            foreach ($validated['branch_permissions'] as $branchId => $permissionIds) {
                $branch = \App\Models\Branch::query()
                    ->whereKey((int) $branchId)
                    ->where('is_active', true)
                    ->whereHas('company', fn ($query) => $query->where('tenant_id', $tenant->id))
                    ->first();
                if (! $branch) {
                    throw ValidationException::withMessages([
                        'branch_permissions' => 'A selected branch is outside this tenant.',
                    ]);
                }
                $assigned = DB::table('user_branch_access')
                    ->where('tenant_id', $tenant->id)
                    ->where('user_id', $target->id)
                    ->where('branch_id', $branch->id)
                    ->exists();
                if (! $assigned) {
                    throw ValidationException::withMessages([
                        'branch_permissions' => 'Permissions can only be assigned to an assigned branch.',
                    ]);
                }

                foreach (array_unique(array_map('intval', (array) $permissionIds)) as $permissionId) {
                    $permission = Permission::query()
                        ->where('scope', 'tenant')
                        ->where('is_owner_protected', false)
                        ->whereKey($permissionId)
                        ->first();
                    if (! $permission) {
                        throw ValidationException::withMessages([
                            'branch_permissions' => 'A selected permission is invalid or protected.',
                        ]);
                    }
                    if (! $this->permissions->allows($request->user(), $tenant, $permission->code)) {
                        throw new AuthorizationException('You cannot grant a permission you do not hold.');
                    }
                    $rows[] = [
                        'tenant_id' => $tenant->id,
                        'company_id' => $branch->company_id,
                        'user_id' => $target->id,
                        'branch_id' => $branch->id,
                        'permission_id' => $permission->id,
                        'effect' => 'allow',
                        'granted_by' => $request->user()->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            if ($rows !== []) {
                DB::table('user_branch_permission_assignments')->insert($rows);
            }
            app(\App\Services\AuditService::class)->record(
                $tenant,
                $request->user(),
                'user.branch_permissions.changed',
                'users',
                $target,
                ['assignments' => $old],
                ['assignments' => $rows],
            );
        });

        return back()->with('status', 'Shop-scoped permissions updated.');
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }
}
