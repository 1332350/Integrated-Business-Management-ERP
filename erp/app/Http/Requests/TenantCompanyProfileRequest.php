<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\TenantContextService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TenantCompanyProfileRequest extends FormRequest
{
    public function authorize(PermissionService $permissions, TenantContextService $tenants): bool
    {
        $user = $this->user();
        $tenant = $user instanceof User ? $tenants->current($user) : null;

        return $user instanceof User
            && $tenant instanceof Tenant
            && $permissions->allows($user, $tenant, 'company.profile.edit');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'company_code' => is_string($this->input('company_code'))
                ? strtoupper(trim($this->input('company_code')))
                : $this->input('company_code'),
            'currency_code' => is_string($this->input('currency_code'))
                ? strtoupper(trim($this->input('currency_code')))
                : $this->input('currency_code'),
        ]);
    }

    public function rules(TenantContextService $tenants): array
    {
        $user = $this->user();
        $tenant = $user instanceof User ? $tenants->current($user) : null;
        $companyId = $tenant instanceof Tenant ? $tenant->companies()->value('id') : null;
        $companyCode = Rule::unique('companies', 'company_code')
            ->where(fn ($query) => $tenant instanceof Tenant
                ? $query->where('tenant_id', $tenant->id)
                : $query->whereNull('tenant_id'));

        if ($companyId !== null) {
            $companyCode->ignore($companyId);
        }

        return [
            'company_code' => ['required', 'string', 'max:24', 'alpha_dash:ascii', $companyCode],
            'name' => ['required', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'default_language' => ['nullable', 'string', 'max:10'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'vat_registration_number' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:5000'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'currency_code' => ['nullable', 'regex:/^[A-Z]{3}$/'],
            'tax_enabled' => ['sometimes', 'boolean'],
            'tax_name' => ['nullable', 'string', 'max:80'],
            'tax_rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
        ];
    }
}
