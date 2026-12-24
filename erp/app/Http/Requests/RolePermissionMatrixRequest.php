<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RolePermissionMatrixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->attributes->get('tenant') instanceof Tenant;
    }

    public function rules(): array
    {
        return [
            'permission_ids' => ['nullable', 'array', 'max:1000'],
            'permission_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('permissions', 'id')->where('scope', 'tenant'),
            ],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
