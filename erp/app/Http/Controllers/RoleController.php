<?php

namespace App\Http\Controllers;

use App\Http\Requests\RolePermissionMatrixRequest;
use App\Http\Requests\RoleRequest;
use App\Models\PermissionModule;
use App\Models\Role;
use App\Models\RoleTemplate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\RoleService;
use App\Services\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly PermissionService $permissions,
    ) {}

    public function index(Request $request): View
    {
        $tenant = $this->tenant($request);
        $search = $request->string('search')->trim()->toString();
        $category = $request->string('category')->trim()->toString();

        $roles = $tenant->roles()
            ->withCount(['users', 'permissions'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('code', 'like', '%'.$search.'%');
            }))
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->when(in_array($request->query('status'), ['active', 'inactive'], true), function ($query) use ($request): void {
                $query->where('is_active', $request->query('status') === 'active');
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('roles.index', [
            'roles' => $roles,
            'categories' => $tenant->roles()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'canCreate' => $this->permissions->allows($this->user($request), $tenant, 'roles.create'),
            'canEdit' => $this->permissions->allows($this->user($request), $tenant, 'roles.edit'),
            'canAssignPermissions' => $this->permissions->allows($this->user($request), $tenant, 'roles.assign_permissions'),
        ]);
    }

    public function create(): View
    {
        return view('roles.create', [
            'role' => new Role,
            'templates' => RoleTemplate::query()->where('code', '!=', 'company-owner')->orderBy('name')->get(),
        ]);
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $template = $request->filled('template_id')
            ? RoleTemplate::query()->findOrFail((int) $request->validated('template_id'))
            : null;
        $role = $this->roles->create($tenant, $this->user($request), $request->safe()->only([
            'name', 'code', 'description', 'category',
        ]), $template);

        return redirect()->route('roles.permissions.edit', $role)
            ->with('status', 'Role created. Review and save its permissions.');
    }

    public function show(Request $request, int $role): View
    {
        $tenant = $this->tenant($request);
        $role = $this->findRole($tenant, $role);

        return view('roles.show', [
            'role' => $role->load(['permissions.module', 'users.profile']),
            'canCreate' => $this->permissions->allows($this->user($request), $tenant, 'roles.create'),
            'canEdit' => $this->permissions->allows($this->user($request), $tenant, 'roles.edit'),
            'canDelete' => $this->permissions->allows($this->user($request), $tenant, 'roles.delete'),
            'canAssignPermissions' => $this->permissions->allows($this->user($request), $tenant, 'roles.assign_permissions'),
        ]);
    }

    public function edit(Request $request, int $role): View
    {
        return view('roles.edit', [
            'role' => $this->findRole($this->tenant($request), $role),
        ]);
    }

    public function update(RoleRequest $request, int $role): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $updatedRole = $this->roles->update(
            $tenant,
            $this->user($request),
            $this->findRole($tenant, $role),
            $request->safe()->only(['name', 'code', 'description', 'category']),
        );

        return redirect()->route('roles.show', $updatedRole)->with('status', 'Role updated.');
    }

    public function destroy(Request $request, int $role): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->roles->delete(
            $tenant,
            $this->user($request),
            $this->findRole($tenant, $role),
            $request->string('reason')->trim()->toString() ?: null,
        );

        return redirect()->route('roles.index')->with('status', 'Role deleted.');
    }

    public function duplicate(Request $request, int $role): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required',
                'string',
                'max:120',
                'alpha_dash:ascii',
                \Illuminate\Validation\Rule::unique('roles', 'code')->where('tenant_id', $tenant->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:80'],
        ]);
        $copy = $this->roles->duplicate($tenant, $this->user($request), $this->findRole($tenant, $role), $validated);

        return redirect()->route('roles.permissions.edit', $copy)->with('status', 'Role duplicated. Review the copied permissions.');
    }

    public function setActive(Request $request, int $role): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $request->validate(['is_active' => ['required', 'boolean']]);
        $this->roles->setActive($tenant, $this->user($request), $this->findRole($tenant, $role), $request->boolean('is_active'));

        return back()->with('status', $request->boolean('is_active') ? 'Role activated.' : 'Role deactivated.');
    }

    public function editPermissions(Request $request, int $role): View
    {
        $tenant = $this->tenant($request);
        $role = $this->findRole($tenant, $role)->load('permissions:id');
        $modules = PermissionModule::query()
            ->where('scope', 'tenant')
            ->with(['permissions' => fn ($query) => $query->where('scope', 'tenant')->orderBy('code')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('roles.permissions', [
            'role' => $role,
            'modules' => $modules,
            'selectedPermissionIds' => $role->permissions->modelKeys(),
        ]);
    }

    public function updatePermissions(RolePermissionMatrixRequest $request, int $role): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->roles->syncPermissions(
            $tenant,
            $this->user($request),
            $this->findRole($tenant, $role),
            $request->validated('permission_ids', []),
            $request->validated('reason'),
        );

        return redirect()->route('roles.show', $role)->with('status', 'Role permissions updated and audited.');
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

    private function findRole(Tenant $tenant, int $role): Role
    {
        return $tenant->roles()->withCount(['users', 'permissions'])->findOrFail($role);
    }
}
