<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesOrder extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id', 'company_id', 'branch_id', 'customer_id', 'source_quotation_id', 'source_type', 'sales_order_number',
        'customer_reference', 'subject', 'description', 'order_date', 'requested_delivery_date', 'expected_delivery_date',
        'currency', 'exchange_rate', 'billing_address_snapshot', 'delivery_address_snapshot', 'contact_snapshot',
        'payment_terms', 'delivery_terms', 'delivery_instructions', 'internal_notes', 'customer_notes', 'subtotal',
        'line_discount_total', 'document_discount', 'document_discount_type', 'tax_total', 'grand_total',
        'issued_subtotal', 'issued_tax_total', 'issued_grand_total', 'status', 'revision_number', 'created_by',
        'approved_by', 'confirmed_by', 'cancellation_reason', 'approved_at', 'confirmed_at', 'cancelled_at', 'closed_at',
        'customer_snapshot', 'company_snapshot', 'branch_snapshot', 'document_settings_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date', 'requested_delivery_date' => 'date', 'expected_delivery_date' => 'date',
            'exchange_rate' => 'decimal:8', 'subtotal' => 'decimal:4', 'line_discount_total' => 'decimal:4',
            'document_discount' => 'decimal:4', 'tax_total' => 'decimal:4', 'grand_total' => 'decimal:4',
            'issued_subtotal' => 'decimal:4', 'issued_tax_total' => 'decimal:4', 'issued_grand_total' => 'decimal:4',
            'approved_at' => 'datetime', 'confirmed_at' => 'datetime', 'cancelled_at' => 'datetime', 'closed_at' => 'datetime',
            'billing_address_snapshot' => 'array', 'delivery_address_snapshot' => 'array', 'contact_snapshot' => 'array',
            'customer_snapshot' => 'array', 'company_snapshot' => 'array', 'branch_snapshot' => 'array', 'document_settings_snapshot' => 'array',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class)->orderBy('display_order');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(SalesOrderRevision::class)->orderByDesc('revision_number');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(SalesOrderApproval::class)->latest();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function sourceQuotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'source_quotation_id');
    }
}
