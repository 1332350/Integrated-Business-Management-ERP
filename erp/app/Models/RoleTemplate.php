<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'category', 'description', 'permission_codes', 'is_system'])]
class RoleTemplate extends Model
{
    protected function casts(): array
    {
        return [
            'permission_codes' => 'array',
            'is_system' => 'boolean',
        ];
    }
}
