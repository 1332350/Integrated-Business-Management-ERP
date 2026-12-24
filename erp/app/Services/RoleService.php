<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleTemplate;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoleService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  array{name: string, code: string, description?: ?string, category?: ?string}  $attributes
     */
    public function create(Tenant $tenant, User $actor, array $attributes, ?RoleTemplate $template = null): Role
    {
        $this->authorize($actor, $tenant, 'roles.create');

        return DB::transaction(function () use ($tenant, $actor, $attributes, $template): Role {
            if ($template?->code === 'company-owner') {
                throw new AuthorizationException('The protected Company Owner role can only be provisioned during tenant setup.');
            }

            $role = $tenant->roles()->create([
                'name' => $attributes['name'],
                'code' => $attributes['code'],
                'description' => $attributes['description'] ?? null,
                'category' => $attributes['category'] ?? $template?->category,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if ($template) {
                $this->authorize($actor, $tenant, 'roles.assign_permissions');
                $codes = $template->permission_codes ?? [];
                $permissions = Permission::query()
                    ->where('scope', 'tenant')
                    ->whereIn('code', $codes)
                    ->get();

                if (count($codes) !== $permissions->count()) {
                    throw ValidationException::withMessages([
                        'template_id' => 'This role template references permissions that are not currently available.',
                    ]);
                }
                foreach ($permissions as $permission) {
                    if ($permission->is_owner_protected || ! $this->permissions->allows($actor, $tenant, $permission->code)) {
                        throw new AuthorizationException('You cannot create a role with permissions you do not hold.');
                    }
                }

                $this->syncPermissions($tenant, $actor, $role, $permissions->modelKeys());
            }

            $this->audit->record($tenant, $actor, 'role.created', 'roles', $role, null, [
                'name' => $role->name,
                'code' => $role->code,
                'category' => $role->category,
            ]);

            return $role->load('permissions');
        });
    }

    /**
     * @param  array{name: string, code: string, description?: ?string, category?: ?string}  $attributes
     */
    public function duplicate(Tenant $tenant, User $actor, Role $source, array $attributes): Role
    {
        $this->authorize($actor, $tenant, 'roles.create');
        $this->assertRoleBelongsToTenant($tenant, $source);

        if ($source->is_owner_role) {
            throw new AuthorizationException('The protected Company Owner role cannot be duplicated.');
        }

        $permissions = $source->permissions()->where('scope', 'tenant')->get();
        if ($permissions->isNotEmpty()) {
            $this->authorize($actor, $tenant, 'roles.assign_permissions');
            foreach ($permissions as $permission) {
                if ($permission->is_owner_protected || ! $this->permissions->allows($actor, $tenant, $permission->code)) {
                    throw new AuthorizationException('You cannot duplicate a role with permissions you do not hold.');
                }
            }
        }

        return DB::transaction(function () use ($tenant, $actor, $source, $attributes, $permissions): Role {
            $role = $tenant->roles()->create([
                'name' => $attributes['name'],
                'code' => $attributes['code'],
                'description' => $attributes['description'] ?? $source->description,
                'category' => $attributes['category'] ?? $source->category,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            if ($permissions->isNotEmpty()) {
                $this->syncPermissions($tenant, $actor, $role, $permissions->modelKeys());
            }
            $this->audit->record($tenant, $actor, 'role.duplicated', 'roles', $role, null, [
                'source_role_id' => $source->id,
                'source_role_code' => $source->code,
                'permission_codes' => $permissions->pluck('code')->all(),
            ]);

            return $role->load('permissions');
        });
    }

    public function setActive(Tenant $tenant, User $actor, Role $role, bool $active): void
    {
        $this->authorize($actor, $tenant, 'roles.edit');
        $this->assertRoleBelongsToTenant($tenant, $role);

        DB::transaction(function () use ($tenant, $actor, $role, $active): void {
            $role = Role::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($role->id);
            if ($role->is_system || $role->is_protected || $role->is_owner_role) {
                throw new AuthorizationException('Protected system roles cannot be deactivated.');
            }
            if ($role->is_active === $active) {
                return;
            }

            $oldActive = $role->is_active;
            $role->is_active = $active;
            $role->updated_by = $actor->id;
            $role->save();
            $this->audit->record($tenant, $actor, $active ? 'role.activated' : 'role.deactivated', 'roles', $role, [
                'is_active' => $oldActive,
            ], [
                'is_active' => $active,
            ]);
        });
    }

    /**
     * @param  array{name?: string, code?: string, description?: ?string, category?: ?string, is_active?: bool}  $attributes
     */
    public function update(Tenant $tenant, User $actor, Role $role, array $attributes): Role
    {
        $this->authorize($actor, $tenant, 'roles.edit');
        $this->assertRoleBelongsToTenant($tenant, $role);

        if ($role->is_protected || $role->is_system) {
            throw new AuthorizationException('System-protected roles cannot be changed.');
        }

        return DB::transaction(function () use ($tenant, $actor, $role, $attributes): Role {
            $role = Role::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($role->id);
            $oldValues = $role->only(['name', 'code', 'description', 'category', 'is_active']);

            $role->fill($attributes);
            $role->updated_by = $actor->id;
            $role->save();

            $this->audit->record($tenant, $actor, 'role.updated', 'roles', $role, $oldValues, $role->only(array_keys($oldValues)));

            return $role->refresh();
        });
    }

    /**
     * @param  list<int>  $permissionIds
     */
    public function syncPermissions(
        Tenant $tenant,
        User $actor,
        Role $role,
        array $permissionIds,
        ?string $reason = null,
    ): Role {
        $this->authorize($actor, $tenant, 'roles.assign_permissions');
        $this->assertRoleBelongsToTenant($tenant, $role);

        if ($role->is_protected || $role->is_system) {
            throw new AuthorizationException('System-protected role permissions cannot be changed.');
        }

        return DB::transaction(function () use ($tenant, $actor, $role, $permissionIds, $reason): Role {
            $role = Role::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($role->id);
            $permissions = Permission::query()
                ->where('scope', 'tenant')
                ->whereIn('id', array_values(array_unique($permissionIds)))
                ->get();

            if ($permissions->count() !== count(array_unique($permissionIds))) {
                throw ValidationException::withMessages([
                    'permission_ids' => 'One or more selected permissions are invalid.',
                ]);
            }

            foreach ($permissions as $permission) {
                if ($permission->is_owner_protected || ! $this->permissions->allows($actor, $tenant, $permission->code)) {
                    throw new AuthorizationException('You cannot grant a permission you do not hold.');
                }
            }

            $oldPermissions = $role->permissions()->where('scope', 'tenant')->get();
            $oldIds = $oldPermissions->modelKeys();
            $newIds = $permissions->modelKeys();
            $changedIds = array_values(array_unique(array_merge(
                array_diff($oldIds, $newIds),
                array_diff($newIds, $oldIds),
            )));
            $restrictedChange = $changedIds !== [] && Permission::query()
                ->whereIn('id', $changedIds)
                ->where('is_restricted', true)
                ->exists();

            if ($restrictedChange && mb_strlen(trim((string) $reason)) < 10) {
                throw ValidationException::withMessages([
                    'reason' => 'Provide a reason of at least 10 characters for changes to restricted permissions.',
                ]);
            }

            $sync = [];
            foreach ($permissions as $permission) {
                $sync[$permission->id] = ['granted_by' => $actor->id];
            }
            $role->permissions()->sync($sync);
            $role->updated_by = $actor->id;
            $role->save();

            $this->audit->record(
                $tenant,
                $actor,
                'role.permissions.updated',
                'roles',
                $role,
                ['permission_codes' => $oldPermissions->pluck('code')->all()],
                ['permission_codes' => $permissions->pluck('code')->all()],
                $reason,
            );

            return $role->load('permissions');
        });
    }

    public function delete(Tenant $tenant, User $actor, Role $role, ?string $reason = null): void
    {
        $this->authorize($actor, $tenant, 'roles.delete');
        $this->assertRoleBelongsToTenant($tenant, $role);

        DB::transaction(function () use ($tenant, $actor, $role, $reason): void {
            $role = Role::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($role->id);

            if ($role->is_protected || $role->is_system || $role->is_owner_role) {
                throw new AuthorizationException('Protected system roles cannot be deleted.');
            }

            if ($role->users()->exists()) {
                throw ValidationException::withMessages([
                    'role' => 'Remove this role from all users before deleting it.',
                ]);
            }

            $oldValues = $role->only(['name', 'code', 'category']);
            $role->delete();
            $this->audit->record($tenant, $actor, 'role.deleted', 'roles', $role, $oldValues, null, $reason);
        });
    }

    public function assign(Tenant $tenant, User $actor, User $target, Role $role): void
    {
        $this->authorize($actor, $tenant, 'users.assign_roles');
        $this->assertRoleBelongsToTenant($tenant, $role);

        DB::transaction(function () use ($tenant, $actor, $target, $role): void {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $membership = $target->tenantMemberships()
                ->where('tenant_id', $tenant->id)
                ->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->lockForUpdate()
                ->firstOrFail();
            $role = Role::query()->where('tenant_id', $tenant->id)->where('is_active', true)->findOrFail($role->id);

            $this->assertDelegable($actor, $tenant, $role);

            if ($role->is_owner_role && ! $this->permissions->allows($actor, $tenant, 'users.owner.transfer')) {
                throw new AuthorizationException('Only a Company Owner can assign Company Owner privileges.');
            }

            if ($membership->account_expires_at?->isPast()) {
                throw ValidationException::withMessages([
                    'user' => 'An expired account cannot receive role assignments.',
                ]);
            }

            $alreadyAssigned = DB::table('user_roles')
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->where('role_id', $role->id)
                ->exists();

            if ($alreadyAssigned) {
                return;
            }

            DB::table('user_roles')->insert([
                'tenant_id' => $tenant->id,
                'user_id' => $target->id,
                'role_id' => $role->id,
                'assigned_by' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->audit->record($tenant, $actor, 'user.role.assigned', 'users', $target, null, [
                'role_code' => $role->code,
            ]);
        });
    }

    public function assertCanAssignRole(Tenant $tenant, User $actor, Role $role): void
    {
        $this->authorize($actor, $tenant, 'users.assign_roles');
        $this->assertRoleBelongsToTenant($tenant, $role);

        if (! $role->is_active) {
            throw ValidationException::withMessages([
                'role_ids' => 'Inactive roles cannot be assigned.',
            ]);
        }

        if ($role->is_owner_role && ! $this->permissions->allows($actor, $tenant, 'users.owner.transfer')) {
            throw new AuthorizationException('Only a Company Owner can assign Company Owner privileges.');
        }

        $this->assertDelegable($actor, $tenant, $role);
    }

    public function remove(Tenant $tenant, User $actor, User $target, Role $role): void
    {
        $this->authorize($actor, $tenant, 'users.assign_roles');
        $this->assertRoleBelongsToTenant($tenant, $role);

        DB::transaction(function () use ($tenant, $actor, $target, $role): void {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $membership = $target->tenantMemberships()
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->firstOrFail();

            $assigned = DB::table('user_roles')
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->where('role_id', $role->id)
                ->exists();

            if (! $assigned) {
                return;
            }

            if ($role->is_owner_role && ! $this->permissions->allows($actor, $tenant, 'users.owner.transfer')) {
                throw new AuthorizationException('Only a Company Owner can remove Company Owner privileges.');
            }

            if ($role->is_owner_role && $membership->status === 'active') {
                $activeOwnerCount = DB::table('user_roles')
                    ->join('roles', function ($join): void {
                        $join->on('roles.id', '=', 'user_roles.role_id')
                            ->on('roles.tenant_id', '=', 'user_roles.tenant_id');
                    })
                    ->join('tenant_memberships', function ($join): void {
                        $join->on('tenant_memberships.tenant_id', '=', 'user_roles.tenant_id')
                            ->on('tenant_memberships.user_id', '=', 'user_roles.user_id');
                    })
                    ->where('user_roles.tenant_id', $tenant->id)
                    ->where('roles.is_owner_role', true)
                    ->where('roles.is_active', true)
                    ->where('tenant_memberships.status', 'active')
                    ->where(fn ($query) => $query->whereNull('tenant_memberships.expires_at')->orWhere('tenant_memberships.expires_at', '>', now()))
                    ->count();

                if ($activeOwnerCount <= 1) {
                    throw ValidationException::withMessages([
                        'role' => 'A tenant must retain at least one active Company Owner.',
                    ]);
                }
            }

            DB::table('user_roles')
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->where('role_id', $role->id)
                ->delete();
            $this->audit->record($tenant, $actor, 'user.role.removed', 'users', $target, [
                'role_code' => $role->code,
            ], null);
        });
    }

    private function authorize(User $actor, Tenant $tenant, string $permission): void
    {
        if (! $this->permissions->allows($actor, $tenant, $permission)) {
            throw new AuthorizationException('You are not authorized to perform this operation.');
        }
    }

    private function assertRoleBelongsToTenant(Tenant $tenant, Role $role): void
    {
        if ($role->tenant_id !== $tenant->id) {
            throw new AuthorizationException('The selected role is not part of this tenant.');
        }
    }

    private function assertDelegable(User $actor, Tenant $tenant, Role $role): void
    {
        foreach ($role->permissions()->where('scope', 'tenant')->get() as $permission) {
            if (! $this->permissions->allows($actor, $tenant, $permission->code)) {
                throw new AuthorizationException('You cannot delegate a role with permissions you do not hold.');
            }
        }
    }
}
