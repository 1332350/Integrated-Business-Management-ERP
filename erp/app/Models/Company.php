<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_code',
    'name',
    'registration_number',
    'vat_registration_number',
    'address',
    'telephone',
    'email',
    'website',
    'logo_path',
    'legal_name',
    'default_language',
    'currency_code',
    'tax_enabled',
    'tax_name',
    'tax_rate',
    'is_active',
])]
class Company extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            if ($company->tenant_id === null && $company->relationLoaded('tenant')) {
                $company->tenant_id = $company->tenant?->id;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'tax_enabled' => 'boolean',
            'tax_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function headOffice(): HasMany
    {
        return $this->branches()->where('branch_type', 'head_office');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
