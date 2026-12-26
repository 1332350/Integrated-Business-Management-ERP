<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tenant_id', 'company_id', 'financial_year_start_month', 'financial_year_start_day', 'financial_year_end_month', 'financial_year_end_day', 'base_currency', 'supported_currencies', 'decimal_precision', 'number_format', 'period_lock_enabled'])]
class FinancialSetting extends Model
{
    protected function casts(): array
    {
        return [
            'supported_currencies' => 'array',
            'period_lock_enabled' => 'boolean',
        ];
    }
}
