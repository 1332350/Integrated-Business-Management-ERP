<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tenant_id', 'company_id', 'period_code', 'starts_at', 'ends_at', 'locked_at', 'locked_by'])]
class FinancialPeriod extends Model
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'locked_at' => 'datetime',
        ];
    }
}
