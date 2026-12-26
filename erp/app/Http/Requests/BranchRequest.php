<?php

namespace App\Http\Requests;

use App\Models\Branch;
use App\Models\Tenant;
use App\Services\TenantContextService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'branch_code' => is_string($this->input('branch_code'))
                ? strtoupper(trim($this->input('branch_code')))
                : $this->input('branch_code'),
        ]);
    }

    public function rules(TenantContextService $tenants): array
    {
        $branch = $this->route('branch');
        $tenant = $this->user() ? $tenants->current($this->user()) : null;
        $branchCode = Rule::unique('branches', 'branch_code')
            ->where(fn ($query) => $tenant instanceof Tenant
                ? $query->where('tenant_id', $tenant->id)
                : $query->whereNull('tenant_id'));

        if ($branch instanceof Branch) {
            $branchCode->ignore($branch->id);
        }

        return [
            'branch_code' => [
                'required',
                'string',
                'max:24',
                'alpha_dash:ascii',
                $branchCode,
            ],
            'branch_name' => ['required', 'string', 'max:160'],
            'branch_type' => ['required', Rule::in(array_keys(Branch::TYPES))],
            'address' => ['nullable', 'string', 'max:5000'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'branch_manager' => ['nullable', 'string', 'max:160'],
            'opening_date' => ['nullable', 'date'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
