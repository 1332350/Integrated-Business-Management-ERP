<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceAdjustment extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'branch_id', 'invoice_id', 'adjustment_type', 'adjustment_number', 'amount', 'reason', 'status', 'created_by', 'approved_by', 'approved_at', 'rejected_by', 'rejected_at', 'rejection_reason', 'posted_at', 'cancelled_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'approved_at' => 'datetime', 'rejected_at' => 'datetime', 'posted_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
