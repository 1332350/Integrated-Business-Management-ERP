<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->attributes->get('tenant') instanceof Tenant;
    }

    public function rules(): array
    {
        $tenant = $this->attributes->get('tenant');
        $role = $this->route('role');
        $roleId = is_numeric($role) ? (int) $role : null;

        if ($roleId) {
            $role = Role::query()->where('tenant_id', $tenant->id)->findOrFail($roleId);
        }

        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required',
                'string',
                'max:120',
                'alpha_dash:ascii',
                Rule::unique('roles', 'code')->where('tenant_id', $tenant->id)->ignore($role?->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:80'],
            'template_id' => ['nullable', 'integer', Rule::exists('role_templates', 'id')],
        ];
    }
}
