<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

#[Fillable([
    'warehouse_code',
    'warehouse_name',
    'warehouse_type',
    'branch_id',
    'address',
    'warehouse_manager',
    'is_active',
])]
class Warehouse extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Warehouse $warehouse): void {
            if (Schema::hasColumn('warehouses', 'tenant_id')
                && $warehouse->tenant_id === null
                && $warehouse->branch) {
                $warehouse->tenant_id = $warehouse->branch->tenant_id
                    ?? $warehouse->branch->company?->tenant_id;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
