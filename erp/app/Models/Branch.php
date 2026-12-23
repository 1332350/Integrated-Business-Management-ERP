<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'branch_code',
    'branch_name',
    'branch_type',
    'address',
    'contact_number',
    'email',
    'branch_manager',
    'opening_date',
    'is_active',
])]
class Branch extends Model
{
    public const TYPES = [
        'head_office' => 'Head Office',
        'retail_shop' => 'Retail Shop',
        'warehouse' => 'Warehouse',
        'other' => 'Other',
    ];

    protected function casts(): array
    {
        return [
            'opening_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
