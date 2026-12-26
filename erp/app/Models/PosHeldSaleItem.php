<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosHeldSaleItem extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'held_sale_id', 'item_code', 'barcode', 'description', 'unit', 'quantity', 'unit_price', 'discount_type', 'discount_value', 'tax_code_id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'discount_value' => 'decimal:4'];
    }
}
