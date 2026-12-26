<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quotation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id', 'company_id', 'branch_id', 'customer_id', 'original_quotation_id', 'quotation_number', 'reference_number', 'subject', 'description',
        'payment_terms', 'delivery_terms', 'internal_notes', 'customer_notes', 'quotation_date', 'valid_until', 'currency',
        'exchange_rate', 'discount_amount', 'discount_type', 'document_discount_type', 'subtotal', 'tax_total', 'grand_total',
        'issued_subtotal', 'issued_tax_total', 'issued_grand_total', 'status', 'revision_number', 'issued_at', 'sent_at',
        'accepted_at', 'rejected_at', 'cancelled_at', 'expires_at', 'created_by', 'approved_by', 'customer_snapshot',
        'company_snapshot', 'branch_snapshot', 'document_settings_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'quotation_date' => 'date', 'valid_until' => 'date', 'exchange_rate' => 'decimal:8',
            'subtotal' => 'decimal:4', 'tax_total' => 'decimal:4', 'grand_total' => 'decimal:4',
            'issued_subtotal' => 'decimal:4', 'issued_tax_total' => 'decimal:4', 'issued_grand_total' => 'decimal:4',
            'issued_at' => 'datetime', 'sent_at' => 'datetime', 'accepted_at' => 'datetime', 'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime', 'expires_at' => 'datetime', 'customer_snapshot' => 'array',
            'company_snapshot' => 'array', 'branch_snapshot' => 'array', 'document_settings_snapshot' => 'array',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class)->orderBy('display_order');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(QuotationRevision::class)->orderByDesc('revision_number');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(QuotationApproval::class)->latest();
    }

    public function conversionHistories(): HasMany
    {
        return $this->hasMany(QuotationConversionHistory::class)->latest();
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
}
