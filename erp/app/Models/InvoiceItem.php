<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'invoice_id', 'sales_order_item_id', 'product_id', 'item_code', 'description', 'unit', 'quantity', 'unit_price', 'discount_type', 'discount_value', 'discount_amount', 'tax_code_id', 'tax_rate_snapshot', 'tax_method_snapshot', 'tax_amount', 'line_subtotal', 'line_total', 'display_order'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'discount_value' => 'decimal:4', 'discount_amount' => 'decimal:4', 'tax_rate_snapshot' => 'decimal:4', 'tax_amount' => 'decimal:4', 'line_subtotal' => 'decimal:4', 'line_total' => 'decimal:4'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function salesOrderItem(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class);
    }
}
