<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'permission_module_id',
    'scope',
    'code',
    'name',
    'action',
    'description',
    'is_restricted',
    'is_owner_protected',
])]
class Permission extends Model
{
    protected function casts(): array
    {
        return [
            'is_restricted' => 'boolean',
            'is_owner_protected' => 'boolean',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(PermissionModule::class, 'permission_module_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions')
            ->withPivot('granted_by')
            ->withTimestamps();
    }

    public function platformRoles(): BelongsToMany
    {
        return $this->belongsToMany(PlatformRole::class, 'platform_role_permissions')
            ->withTimestamps();
    }
}
