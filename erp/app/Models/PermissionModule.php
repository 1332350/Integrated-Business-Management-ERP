<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['scope', 'code', 'name', 'description', 'sort_order'])]
class PermissionModule extends Model
{
    public function permissions(): HasMany
    {
        return $this->hasMany(Permission::class);
    }
}
