<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerPaymentAllocation extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'customer_id', 'customer_payment_id', 'amount', 'allocation_type'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }
}
