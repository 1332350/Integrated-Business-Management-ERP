<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'tenant_id',
    'user_id',
    'all_branches',
    'all_branches_read_only',
    'default_branch_id',
    'default_branch_company_id',
    'all_warehouses',
    'all_warehouses_read_only',
    'default_warehouse_id',
    'default_warehouse_branch_id',
    'default_warehouse_company_id',
])]
class UserAccessPolicy extends Model
{
    protected function casts(): array
    {
        return [
            'all_branches' => 'boolean',
            'all_branches_read_only' => 'boolean',
            'all_warehouses' => 'boolean',
            'all_warehouses_read_only' => 'boolean',
        ];
    }
}
