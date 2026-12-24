<?php

namespace App\Http\Requests;

use App\Models\User;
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
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where(fn ($query) => $query->where('tenant_id', app(TenantContextService::class)->current($this->user())->id)),
            ],
            'account_expires_at' => ['nullable', 'date', 'after:today'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
