<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tenant_id', 'company_id', 'branch_id', 'document_type', 'period_key', 'sequence_number', 'document_number'])]
class IssuedDocumentNumber extends Model
{
    protected function casts(): array
    {
        return [
            'sequence_number' => 'integer',
        ];
    }
}
