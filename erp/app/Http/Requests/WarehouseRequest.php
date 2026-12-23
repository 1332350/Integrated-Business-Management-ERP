<?php

namespace App\Http\Requests;

use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'warehouse_code' => is_string($this->input('warehouse_code'))
                ? strtoupper(trim($this->input('warehouse_code')))
                : $this->input('warehouse_code'),
        ]);
    }

    public function rules(): array
    {
        $warehouse = $this->route('warehouse');
        $warehouseCode = Rule::unique('warehouses', 'warehouse_code');

        if ($warehouse instanceof Warehouse) {
            $warehouseCode->ignore($warehouse->id);
        }

        return [
            'warehouse_code' => [
                'required',
                'string',
                'max:24',
                'alpha_dash:ascii',
                $warehouseCode,
            ],
            'warehouse_name' => ['required', 'string', 'max:160'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'address' => ['nullable', 'string', 'max:5000'],
            'warehouse_manager' => ['nullable', 'string', 'max:160'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
