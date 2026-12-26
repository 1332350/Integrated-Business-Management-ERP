<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceRevision extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'invoice_id', 'revision_number', 'created_by', 'snapshot'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }
}
