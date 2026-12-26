<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\UserAccessPolicy;
use App\Models\UserBranchAccess;
use App\Models\UserWarehouseAccess;
use App\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LocationAccessService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  array<int, string>  $branchAccess
     */
    public function configureBranches(
        Tenant $tenant,
        User $actor,
        User $target,
        array $branchAccess,
        bool $allBranches,
        bool $allReadOnly,
        ?int $defaultBranchId,
        ?string $reason = null,
    ): void {
        $this->authorize($tenant, $actor, $target, 'branches.manage_access');
        $branchAccess = $this->normalizeAccess($branchAccess);
        $branchIds = array_keys($branchAccess);
        $validBranches = Branch::query()
            ->whereIn('id', $branchIds)
            ->where('is_active', true)
            ->whereHas('company', fn ($query) => $query->where('tenant_id', $tenant->id))
            ->get(['id', 'company_id']);
        $validIds = $validBranches->modelKeys();

        if (count($validIds) !== count($branchIds)) {
            throw ValidationException::withMessages([
                'branch_access' => 'One or more selected branches do not belong to this workspace.',
            ]);
        }
        $this->validateDefault($defaultBranchId, $allBranches, $branchIds, fn (int $id) => Branch::query()
            ->whereKey($id)->where('is_active', true)
            ->whereHas('company', fn ($query) => $query->where('tenant_id', $tenant->id))->exists(), 'default_branch_id');
        $this->assertDelegableBranchAccess($tenant, $actor, $branchAccess, $allBranches, $allReadOnly);
        $branchesById = $validBranches->keyBy('id');

        DB::transaction(function () use ($tenant, $actor, $target, $branchAccess, $branchesById, $allBranches, $allReadOnly, $defaultBranchId, $reason): void {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $this->membership($tenant, $target, true);
            $oldValues = [
                'all_branches' => (bool) UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->value('all_branches'),
                'branches' => UserBranchAccess::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)
                    ->orderBy('branch_id')->get(['branch_id', 'access_level'])->toArray(),
            ];

            UserBranchAccess::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->delete();
            if (! $allBranches && $branchAccess !== []) {
                $rows = [];
                foreach ($branchAccess as $branchId => $level) {
                    $rows[] = [
                        'tenant_id' => $tenant->id,
                        'user_id' => $target->id,
                        'company_id' => $branchesById[$branchId]->company_id,
                        'branch_id' => $branchId,
                        'access_level' => $level,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                DB::table('user_branch_access')->insert($rows);
            }

            $defaultBranchCompanyId = $defaultBranchId
                ? Branch::query()->whereKey($defaultBranchId)->value('company_id')
                : null;
            UserAccessPolicy::query()->updateOrCreate([
                'tenant_id' => $tenant->id,
                'user_id' => $target->id,
            ], [
                'all_branches' => $allBranches,
                'all_branches_read_only' => $allReadOnly,
                'default_branch_id' => $defaultBranchId,
                'default_branch_company_id' => $defaultBranchCompanyId,
            ]);

            $this->audit->record($tenant, $actor, 'user.branch_access.changed', 'users', $target, $oldValues, [
                'all_branches' => $allBranches,
                'all_branches_read_only' => $allReadOnly,
                'default_branch_id' => $defaultBranchId,
                'branches' => $allBranches ? [] : $branchAccess,
            ], $reason);
        });
    }

    /**
     * @param  array<int, string>  $warehouseAccess
     */
    public function configureWarehouses(
        Tenant $tenant,
        User $actor,
        User $target,
        array $warehouseAccess,
        bool $allWarehouses,
        bool $allReadOnly,
        ?int $defaultWarehouseId,
        ?string $reason = null,
    ): void {
        $this->authorize($tenant, $actor, $target, 'warehouses.manage_access');
        $warehouseAccess = $this->normalizeAccess($warehouseAccess);
        $warehouseIds = array_keys($warehouseAccess);
        $validWarehouses = Warehouse::query()
            ->whereIn('id', $warehouseIds)
            ->where('is_active', true)
            ->whereHas('branch.company', fn ($query) => $query->where('tenant_id', $tenant->id))
            ->with('branch:id,company_id')
            ->get(['id', 'branch_id']);
        $validIds = $validWarehouses->modelKeys();

        if (count($validIds) !== count($warehouseIds)) {
            throw ValidationException::withMessages([
                'warehouse_access' => 'One or more selected warehouses do not belong to this workspace.',
            ]);
        }
        $policy = UserAccessPolicy::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $target->id)
            ->first();
        $assignedBranchIds = $policy?->all_branches
            ? null
            : UserBranchAccess::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $target->id)
                ->pluck('branch_id')
                ->map(fn ($id) => (int) $id)
                ->all();

        foreach ($validWarehouses as $warehouse) {
            if ($assignedBranchIds !== null
                && ! in_array((int) $warehouse->branch_id, $assignedBranchIds, true)) {
                throw ValidationException::withMessages([
                    'warehouse_access' => 'Warehouses must belong to one of the user’s assigned branches.',
                ]);
            }
        }
        $this->validateDefault($defaultWarehouseId, $allWarehouses, $warehouseIds, fn (int $id) => Warehouse::query()
            ->whereKey($id)->where('is_active', true)
            ->whereHas('branch.company', fn ($query) => $query->where('tenant_id', $tenant->id))->exists(), 'default_warehouse_id');
        $this->assertDelegableWarehouseAccess($tenant, $actor, $warehouseAccess, $allWarehouses, $allReadOnly);
        $warehousesById = $validWarehouses->keyBy('id');

        DB::transaction(function () use ($tenant, $actor, $target, $warehouseAccess, $warehousesById, $allWarehouses, $allReadOnly, $defaultWarehouseId, $reason): void {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $this->membership($tenant, $target, true);
            $oldValues = [
                'all_warehouses' => (bool) UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->value('all_warehouses'),
                'warehouses' => UserWarehouseAccess::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)
                    ->orderBy('warehouse_id')->get(['warehouse_id', 'access_level'])->toArray(),
            ];

            UserWarehouseAccess::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id)->delete();
            if (! $allWarehouses && $warehouseAccess !== []) {
                $rows = [];
                foreach ($warehouseAccess as $warehouseId => $level) {
                    $rows[] = [
                        'tenant_id' => $tenant->id,
                        'user_id' => $target->id,
                        'company_id' => $warehousesById[$warehouseId]->branch->company_id,
                        'branch_id' => $warehousesById[$warehouseId]->branch_id,
                        'warehouse_id' => $warehouseId,
                        'access_level' => $level,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                DB::table('user_warehouse_access')->insert($rows);
            }

            $defaultWarehouse = $defaultWarehouseId
                ? Warehouse::query()->with('branch:id,company_id')->findOrFail($defaultWarehouseId)
                : null;
            UserAccessPolicy::query()->updateOrCreate([
                'tenant_id' => $tenant->id,
                'user_id' => $target->id,
            ], [
                'all_warehouses' => $allWarehouses,
                'all_warehouses_read_only' => $allReadOnly,
                'default_warehouse_id' => $defaultWarehouseId,
                'default_warehouse_branch_id' => $defaultWarehouse?->branch_id,
                'default_warehouse_company_id' => $defaultWarehouse?->branch?->company_id,
            ]);

            $this->audit->record($tenant, $actor, 'user.warehouse_access.changed', 'users', $target, $oldValues, [
                'all_warehouses' => $allWarehouses,
                'all_warehouses_read_only' => $allReadOnly,
                'default_warehouse_id' => $defaultWarehouseId,
                'warehouses' => $allWarehouses ? [] : $warehouseAccess,
            ], $reason);
        });
    }

    public function canAccessBranch(User $user, Tenant $tenant, Branch $branch, bool $write = false): bool
    {
        if (! $this->activeMember($tenant, $user) || ! $branch->is_active || $branch->company()->where('tenant_id', $tenant->id)->doesntExist()) {
            return false;
        }
        if ($this->isOwner($tenant, $user)) {
            return true;
        }

        $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
        if ($policy?->all_branches) {
            return ! $write || ! $policy->all_branches_read_only;
        }

        $access = UserBranchAccess::query()->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)->where('branch_id', $branch->id)->value('access_level');

        return $access !== null && (! $write || $access === 'manage');
    }

    public function canAccessWarehouse(User $user, Tenant $tenant, Warehouse $warehouse, bool $write = false): bool
    {
        if (! $this->activeMember($tenant, $user)
            || ! $warehouse->is_active
            || $warehouse->branch()->where('is_active', true)
                ->whereHas('company', fn ($query) => $query->where('tenant_id', $tenant->id))->doesntExist()) {
            return false;
        }
        if ($this->isOwner($tenant, $user)) {
            return true;
        }

        $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
        if ($policy?->all_warehouses) {
            return ! $write || ! $policy->all_warehouses_read_only;
        }

        $access = UserWarehouseAccess::query()->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)->where('warehouse_id', $warehouse->id)->value('access_level');

        return $access !== null && (! $write || $access === 'manage');
    }

    private function authorize(Tenant $tenant, User $actor, User $target, string $permission): void
    {
        if (! $this->permissions->allows($actor, $tenant, $permission)) {
            throw new AuthorizationException('You are not authorized to manage location access in this workspace.');
        }
        $this->membership($tenant, $target);
    }

    private function membership(Tenant $tenant, User $target, bool $lock = false): TenantMembership
    {
        $query = TenantMembership::query()->where('tenant_id', $tenant->id)->where('user_id', $target->id);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function activeMember(Tenant $tenant, User $user): bool
    {
        return $tenant->status === 'active'
            && $user->tenantMemberships()->where('tenant_id', $tenant->id)->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($query) => $query->whereNull('account_expires_at')->orWhere('account_expires_at', '>', now()))
                ->exists();
    }

    /**
     * @param  array<int|string, string>  $access
     * @return array<int, string>
     */
    private function normalizeAccess(array $access): array
    {
        $normalized = [];
        foreach ($access as $id => $level) {
            if (! is_numeric($id) || ! in_array($level, ['manage', 'read_only'], true)) {
                throw ValidationException::withMessages(['access' => 'Location access selections are invalid.']);
            }
            $normalized[(int) $id] = $level;
        }

        return $normalized;
    }

    /**
     * @param  list<int>  $selectedIds
     */
    private function validateDefault(?int $defaultId, bool $all, array $selectedIds, callable $belongsToTenant, string $field): void
    {
        if ($defaultId === null) {
            return;
        }
        if (! $belongsToTenant($defaultId) || (! $all && ! in_array($defaultId, $selectedIds, true))) {
            throw ValidationException::withMessages([$field => 'The default location must be included in this user’s authorized locations.']);
        }
    }

    /**
     * @param  array<int, string>  $access
     */
    private function assertDelegableBranchAccess(Tenant $tenant, User $actor, array $access, bool $all, bool $allReadOnly): void
    {
        $this->assertDelegableLocations($tenant, $actor, $access, $all, $allReadOnly, 'branch');
    }

    /**
     * @param  array<int, string>  $access
     */
    private function assertDelegableWarehouseAccess(Tenant $tenant, User $actor, array $access, bool $all, bool $allReadOnly): void
    {
        $this->assertDelegableLocations($tenant, $actor, $access, $all, $allReadOnly, 'warehouse');
    }

    /**
     * @param  array<int, string>  $access
     */
    private function assertDelegableLocations(Tenant $tenant, User $actor, array $access, bool $all, bool $allReadOnly, string $kind): void
    {
        if ($this->isOwner($tenant, $actor)) {
            return;
        }

        $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $actor->id)->first();
        $allFlag = $kind === 'branch' ? 'all_branches' : 'all_warehouses';
        $allReadOnlyFlag = $kind === 'branch' ? 'all_branches_read_only' : 'all_warehouses_read_only';
        if ($all && (! $policy?->$allFlag || ($policy->$allReadOnlyFlag && ! $allReadOnly))) {
            throw new AuthorizationException('You cannot delegate access beyond your own location scope.');
        }

        foreach ($access as $id => $level) {
            $canAccess = $kind === 'branch'
                ? $this->canAccessBranch($actor, $tenant, Branch::query()->findOrFail($id))
                : $this->canAccessWarehouse($actor, $tenant, Warehouse::query()->findOrFail($id));
            $canWrite = $kind === 'branch'
                ? $this->canAccessBranch($actor, $tenant, Branch::query()->findOrFail($id), true)
                : $this->canAccessWarehouse($actor, $tenant, Warehouse::query()->findOrFail($id), true);
            if (! $canAccess || ($level === 'manage' && ! $canWrite)) {
                throw new AuthorizationException('You cannot delegate access beyond your own location scope.');
            }
        }
    }

    public function isOwner(Tenant $tenant, User $user): bool
    {
        return DB::table('user_roles')
            ->join('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_roles.role_id')
                    ->on('roles.tenant_id', '=', 'user_roles.tenant_id');
            })
            ->where('user_roles.tenant_id', $tenant->id)
            ->where('user_roles.user_id', $user->id)
            ->where('roles.is_owner_role', true)
            ->where('roles.is_active', true)
            ->exists();
    }
}
