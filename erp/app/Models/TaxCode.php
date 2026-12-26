<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tenant_id', 'company_id', 'code', 'name', 'rate', 'calculation_method', 'is_active', 'effective_from', 'effective_to', 'tax_registration_number', 'reporting_code'])]
class TaxCode extends Model
{
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'is_active' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }
}
