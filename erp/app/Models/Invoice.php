<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use SoftDeletes;

    protected $fillable = ['tenant_id', 'company_id', 'branch_id', 'customer_id', 'sales_order_id', 'source_type', 'invoice_number', 'reference_number', 'terms', 'notes', 'invoice_date', 'due_date', 'currency', 'exchange_rate', 'subtotal', 'document_discount', 'document_discount_type', 'tax_total', 'grand_total', 'total_credited', 'total_debited', 'issued_subtotal', 'issued_tax_total', 'issued_grand_total', 'status', 'revision_number', 'issued_at', 'cancelled_at', 'cancellation_reason', 'approved_at', 'rejected_at', 'rejection_reason', 'created_by', 'approved_by', 'customer_snapshot', 'company_snapshot', 'branch_snapshot', 'document_settings_snapshot'];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date', 'due_date' => 'date', 'exchange_rate' => 'decimal:8', 'subtotal' => 'decimal:4',
            'document_discount' => 'decimal:4', 'tax_total' => 'decimal:4', 'grand_total' => 'decimal:4',
            'total_credited' => 'decimal:4', 'total_debited' => 'decimal:4', 'issued_subtotal' => 'decimal:4',
            'issued_tax_total' => 'decimal:4', 'issued_grand_total' => 'decimal:4', 'issued_at' => 'datetime',
            'cancelled_at' => 'datetime', 'approved_at' => 'datetime', 'rejected_at' => 'datetime',
            'customer_snapshot' => 'array', 'company_snapshot' => 'array', 'branch_snapshot' => 'array', 'document_settings_snapshot' => 'array',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('display_order');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(InvoiceRevision::class)->orderByDesc('revision_number');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(InvoiceStatusHistory::class)->latest();
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(InvoiceApproval::class)->latest();
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(InvoicePaymentAllocation::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(InvoiceAdjustment::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function paidAmount(): string
    {
        $paid = (string) $this->allocations()->whereHas('payment', fn ($q) => $q->where('status', 'posted'))->sum('amount');

        return $paid ?: '0';
    }

    public function outstandingAmount(): string
    {
        $factor = 10000;
        $decimal = static function ($value): int {
            $text = trim((string) $value);
            if ($text === '') {
                return 0;
            }
            [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
            $fraction = str_pad(substr($fraction, 0, 4), 4, '0');

            return ((int) $whole * 10000) + (int) $fraction;
        };
        $paid = $decimal($this->paidAmount());
        $credited = $decimal($this->total_credited);
        $debited = $decimal($this->total_debited);
        $base = $decimal($this->issued_grand_total ?: $this->grand_total);
        $out = max(0, $base - $credited + $debited - $paid);
        $whole = intdiv($out, $factor);
        $fraction = str_pad((string) ($out % $factor), 4, '0', STR_PAD_LEFT);

        return rtrim($whole.'.'.$fraction, '0');
    }
}
