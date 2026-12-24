<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantProvisioningService
{
    public function __construct(private readonly AuditService $audit) {}

    public function ensureOwnerRole(Tenant $tenant, ?User $actor = null): Role
    {
        return DB::transaction(function () use ($tenant, $actor): Role {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            return $this->createOwnerRole($tenant, $actor);
        });
    }

    public function provision(Company $company, User $owner, string $name, string $slug): Tenant
    {
        return DB::transaction(function () use ($company, $owner, $name, $slug): Tenant {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);

            if ($company->tenant_id !== null) {
                throw ValidationException::withMessages([
                    'company' => 'This company is already assigned to a tenant.',
                ]);
            }

            $tenant = Tenant::query()->create([
                'name' => $name,
                'slug' => $slug,
            ]);
            $company->tenant()->associate($tenant);
            $company->save();

            $tenant->memberships()->create([
                'user_id' => $owner->id,
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $ownerRole = $this->createOwnerRole($tenant, null);

            DB::table('user_roles')->insert([
                'tenant_id' => $tenant->id,
                'user_id' => $owner->id,
                'role_id' => $ownerRole->id,
                'assigned_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record($tenant, null, 'tenant.owner.provisioned', 'tenants', $owner, null, [
                'company_id' => $company->id,
                'owner_role_id' => $ownerRole->id,
            ]);

            return $tenant->load(['companies', 'memberships.user']);
        });
    }

    private function createOwnerRole(Tenant $tenant, ?User $actor): Role
    {
        $ownerRole = Role::query()
            ->where('tenant_id', $tenant->id)
            ->where('code', 'company-owner')
            ->lockForUpdate()
            ->first();

        if ($ownerRole && ! $ownerRole->is_owner_role) {
            throw ValidationException::withMessages([
                'owner' => 'The protected Company Owner role code is already used by a different role.',
            ]);
        }

        $permissions = Permission::query()->where('scope', 'tenant')->get(['id']);
        if ($permissions->isEmpty()) {
            throw ValidationException::withMessages([
                'owner' => 'The tenant permission catalogue is unavailable. Seed the access-control catalogue before onboarding an owner.',
            ]);
        }

        if (! $ownerRole) {
            $ownerRole = $tenant->roles()->create([
                'name' => 'Company Owner',
                'code' => 'company-owner',
                'description' => 'Protected tenant ownership role.',
                'category' => 'Ownership',
                'is_system' => true,
                'is_protected' => true,
                'is_owner_role' => true,
                'is_active' => true,
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);
        } else {
            $ownerRole->fill([
                'name' => 'Company Owner',
                'description' => 'Protected tenant ownership role.',
                'category' => 'Ownership',
                'is_system' => true,
                'is_protected' => true,
                'is_owner_role' => true,
                'is_active' => true,
                'updated_by' => $actor?->id,
            ])->save();
        }

        $permissionIds = $permissions->mapWithKeys(fn (Permission $permission) => [
            $permission->id => ['granted_by' => $actor?->id],
        ])->all();
        $ownerRole->permissions()->sync($permissionIds);

        if ($actor && ! $ownerRole->wasRecentlyCreated) {
            return $ownerRole;
        }

        $this->audit->record($tenant, $actor, 'tenant.owner_role.provisioned', 'roles', $ownerRole, null, [
            'role_code' => $ownerRole->code,
            'permission_count' => count($permissionIds),
        ]);

        return $ownerRole;
    }
}
