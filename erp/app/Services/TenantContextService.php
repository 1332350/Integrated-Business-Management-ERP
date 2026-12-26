<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\Branch;
use App\Models\UserAccessPolicy;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class TenantContextService
{
    public function __construct(
        private readonly Request $request,
        private readonly LocationAccessService $locations,
    ) {}

    /**
     * @return Collection<int, Tenant>
     */
    public function availableFor(User $user): Collection
    {
        if ($user->is_admin) {
            return collect();
        }

        return Tenant::query()
            ->where('status', 'active')
            ->whereHas('memberships', function (Builder $query) use ($user): void {
                $query->where('user_id', $user->id)
                    ->where('status', 'active')
                    ->where(fn (Builder $query) => $query->whereNull('account_expires_at')->orWhere('account_expires_at', '>', now()))
                    ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
            })
            ->orderBy('name')
            ->get();
    }

    public function current(User $user): ?Tenant
    {
        $available = $this->availableFor($user);
        $selectedTenantId = $this->request->session()->get('active_tenant_id');

        if (is_numeric($selectedTenantId)) {
            $selected = $available->firstWhere('id', (int) $selectedTenantId);
            if ($selected) {
                return $selected;
            }

            $this->request->session()->forget('active_tenant_id');
        }

        return $available->count() === 1 ? $available->first() : null;
    }

    public function select(User $user, int $tenantId): Tenant
    {
        $tenant = $this->availableFor($user)->firstWhere('id', $tenantId);

        abort_unless($tenant, 403, 'You do not have active membership in that tenant.');

        $this->request->session()->put('active_tenant_id', $tenant->id);
        $this->request->session()->forget(['active_branch_id', 'active_warehouse_id']);

        $policy = UserAccessPolicy::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->first();
        $branchId = $policy?->default_branch_id;
        if ($branchId === null && $this->locations->isOwner($tenant, $user)) {
            $branchId = $tenant->companies()
                ->with(['branches' => fn ($query) => $query->where('branch_type', 'head_office')->where('is_active', true)])
                ->get()
                ->pluck('branches')
                ->flatten()
                ->first()?->id;
        }
        $branch = $branchId
            ? Branch::query()->where('is_active', true)
                ->whereHas('company', fn (Builder $query) => $query->where('tenant_id', $tenant->id))
                ->find($branchId)
            : null;
        if ($branch && $this->locations->canAccessBranch($user, $tenant, $branch)) {
            $this->request->session()->put('active_branch_id', $branch->id);
        } else {
            $branch = null;
        }

        $warehouseId = $policy?->default_warehouse_id;
        if ($warehouseId === null && $branch && $this->locations->isOwner($tenant, $user)) {
            $warehouseId = $branch->warehouses()->where('is_active', true)->value('id');
        }
        $warehouse = $warehouseId
            ? Warehouse::query()->where('is_active', true)
                ->whereHas('branch.company', fn (Builder $query) => $query->where('tenant_id', $tenant->id))
                ->find($warehouseId)
            : null;
        if ($warehouse
            && (! $branch || (int) $warehouse->branch_id === (int) $branch->id)
            && $this->locations->canAccessWarehouse($user, $tenant, $warehouse)) {
            $this->request->session()->put('active_warehouse_id', $warehouse->id);
        }

        return $tenant;
    }
}
