<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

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
    protected static function booted(): void
    {
        static::creating(function (Branch $branch): void {
            if (Schema::hasColumn('branches', 'tenant_id')
                && $branch->tenant_id === null
                && $branch->company) {
                $branch->tenant_id = $branch->company->tenant_id;
            }
        });
    }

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
