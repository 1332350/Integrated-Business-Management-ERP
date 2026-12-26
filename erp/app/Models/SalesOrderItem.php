<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderItem extends Model
{
    protected $fillable = [
        'tenant_id', 'company_id', 'sales_order_id', 'product_id', 'item_code', 'description', 'unit', 'ordered_quantity', 'invoiced_quantity',
        'fulfilled_quantity', 'cancelled_quantity', 'unit_price', 'discount_type', 'discount_value', 'discount_amount',
        'tax_code_id', 'tax_rate_snapshot', 'tax_method_snapshot', 'tax_amount', 'line_subtotal', 'line_total', 'display_order',
    ];

    protected function casts(): array
    {
        return [
            'ordered_quantity' => 'decimal:4', 'invoiced_quantity' => 'decimal:4', 'fulfilled_quantity' => 'decimal:4', 'cancelled_quantity' => 'decimal:4',
            'unit_price' => 'decimal:4', 'discount_value' => 'decimal:4', 'discount_amount' => 'decimal:4',
            'tax_rate_snapshot' => 'decimal:4', 'tax_amount' => 'decimal:4', 'line_subtotal' => 'decimal:4', 'line_total' => 'decimal:4',
        ];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }
}
