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

        return view('users.permission-overrides', compact(
            'tenant',
            'target',
            'modules',
            'rolePermissionIds',
            'currentOverrides',
            'effectiveCodes',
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

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }
}
