<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosSale extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'branch_id', 'terminal_id', 'session_id', 'cashier_id', 'customer_id', 'invoice_id', 'payment_id', 'pos_number', 'checkout_key', 'subtotal', 'discount_total', 'tax_total', 'grand_total', 'cash_tendered', 'change_amount', 'payment_breakdown', 'status'];

    protected function casts(): array
    {
        return ['subtotal' => 'decimal:4', 'discount_total' => 'decimal:4', 'tax_total' => 'decimal:4', 'grand_total' => 'decimal:4', 'cash_tendered' => 'decimal:4', 'change_amount' => 'decimal:4', 'payment_breakdown' => 'array'];
    }
}
