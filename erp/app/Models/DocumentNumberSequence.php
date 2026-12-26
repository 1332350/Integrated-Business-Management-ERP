<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tenant_id', 'company_id', 'branch_id', 'document_type', 'prefix', 'use_financial_year', 'padding', 'reset_policy', 'period_key', 'last_number', 'separator'])]
class DocumentNumberSequence extends Model
{
    protected function casts(): array
    {
        return [
            'use_financial_year' => 'boolean',
            'last_number' => 'integer',
        ];
    }
}
