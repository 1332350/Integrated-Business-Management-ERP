<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Services\PermissionService;
use App\Services\TenantContextService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteUserRequest extends FormRequest
{
    public function authorize(PermissionService $permissions, TenantContextService $tenants): bool
    {
        $user = $this->user();
        $tenant = $user instanceof User ? $tenants->current($user) : null;

        return $user instanceof User
            && $tenant !== null
            && $permissions->allows($user, $tenant, 'users.create');
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'display_name' => ['nullable', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255'],
            'mobile_number' => ['nullable', 'string', 'max:40'],
            'employee_code' => ['nullable', 'string', 'max:80'],
            'department' => ['nullable', 'string', 'max:120'],
            'designation' => ['nullable', 'string', 'max:120'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => [
                'nullable',
                'integer',
                Rule::exists('roles', 'id')->where(fn ($query) => $query->where('tenant_id', app(TenantContextService::class)->current($this->user())->id)),
            ],
            'account_expires_at' => ['nullable', 'date', 'after:today'],
            'company_id' => ['nullable', 'integer'],
            'branch_access' => ['nullable', 'array'],
            'branch_access.*' => ['nullable', 'in:manage,read_only'],
            'all_branches' => ['nullable', 'boolean'],
            'all_branches_read_only' => ['nullable', 'boolean'],
            'default_branch_id' => ['nullable', 'integer'],
            'warehouse_access' => ['nullable', 'array'],
            'warehouse_access.*' => ['nullable', 'in:manage,read_only'],
            'all_warehouses' => ['nullable', 'boolean'],
            'all_warehouses_read_only' => ['nullable', 'boolean'],
            'default_warehouse_id' => ['nullable', 'integer'],
            'branch_permissions' => ['nullable', 'array'],
            'branch_permissions.*' => ['nullable', 'array'],
            'branch_permissions.*.*' => ['nullable', 'integer'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $tenant = app(TenantContextService::class)->current($this->user());
            if (! $tenant) {
                return;
            }

            $companyId = $this->filled('company_id') ? (int) $this->input('company_id') : null;
            if ($companyId !== null
                && ! $tenant->companies()->whereKey($companyId)->exists()) {
                $validator->errors()->add('company_id', 'The selected company does not belong to this tenant.');
            }

            $branchIds = array_keys(array_filter(
                (array) $this->input('branch_access', []),
                fn ($level) => $level === 'manage' || $level === 'read_only',
            ));
            foreach ($branchIds as $branchId) {
                $branch = Branch::query()->with('company')
                    ->whereKey((int) $branchId)
                    ->where('is_active', true)
                    ->first();
                if (! $branch
                    || (int) $branch->company?->tenant_id !== (int) $tenant->id
                    || ($companyId !== null && (int) $branch->company_id !== $companyId)) {
                    $validator->errors()->add('branch_access', 'A selected branch is outside the tenant or selected company.');
                    break;
                }
            }

            $defaultBranchId = $this->filled('default_branch_id') ? (int) $this->input('default_branch_id') : null;
            if ($defaultBranchId !== null && ! in_array($defaultBranchId, array_map('intval', $branchIds), true)) {
                $validator->errors()->add('default_branch_id', 'The default branch must be included in the assigned branches.');
            }

            $warehouseIds = array_keys(array_filter(
                (array) $this->input('warehouse_access', []),
                fn ($level) => $level === 'manage' || $level === 'read_only',
            ));
            foreach ($warehouseIds as $warehouseId) {
                $warehouse = Warehouse::query()->with('branch.company')
                    ->whereKey((int) $warehouseId)
                    ->where('is_active', true)
                    ->first();
                if (! $warehouse
                    || (int) $warehouse->branch?->company?->tenant_id !== (int) $tenant->id
                    || ($companyId !== null && (int) $warehouse->branch?->company_id !== $companyId)
                    || (! $this->boolean('all_branches') && ! in_array((int) $warehouse->branch_id, array_map('intval', $branchIds), true))) {
                    $validator->errors()->add('warehouse_access', 'A selected warehouse is outside the selected company or assigned branches.');
                    break;
                }
            }

            $defaultWarehouseId = $this->filled('default_warehouse_id') ? (int) $this->input('default_warehouse_id') : null;
            if ($defaultWarehouseId !== null && ! in_array($defaultWarehouseId, array_map('intval', $warehouseIds), true)) {
                $validator->errors()->add('default_warehouse_id', 'The default warehouse must be included in the assigned warehouses.');
            }

            foreach ((array) $this->input('branch_permissions', []) as $branchId => $permissionIds) {
                if (! in_array((int) $branchId, array_map('intval', $branchIds), true)) {
                    $validator->errors()->add('branch_permissions', 'Permissions can only be assigned to selected branches.');
                    break;
                }
                foreach ((array) $permissionIds as $permissionId) {
                    $permission = \App\Models\Permission::query()
                        ->where('scope', 'tenant')
                        ->where('is_owner_protected', false)
                        ->whereKey((int) $permissionId)
                        ->first();
                    if (! $permission) {
                        $validator->errors()->add('branch_permissions', 'A selected permission is invalid or protected.');
                        break 2;
                    }
                    if (! app(PermissionService::class)->allows($this->user(), $tenant, $permission->code)) {
                        $validator->errors()->add('branch_permissions', 'You cannot grant a permission you do not hold.');
                        break 2;
                    }
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
