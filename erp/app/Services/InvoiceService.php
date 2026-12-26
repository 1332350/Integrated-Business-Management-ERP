<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\DocumentNumberSequence;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\InvoiceApproval;
use App\Models\InvoiceItem;
use App\Models\InvoicePaymentAllocation;
use App\Models\InvoiceRevision;
use App\Models\InvoiceStatusHistory;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(
        private readonly QuotationService $quotations,
        private readonly SystemConfigurationService $configuration,
        private readonly PermissionService $permissions,
        private readonly AuditService $audit,
    ) {}

    public function createDirect(Tenant $tenant, Company $company, ?Branch $branch, Customer $customer, User $actor, array $data): Invoice
    {
        return DB::transaction(function () use ($tenant, $company, $branch, $customer, $actor, $data): Invoice {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $number = $this->allocateNumber($tenant, $company, $branch, 'invoice', 'INV');
            $calculated = $this->quotations->calculate($tenant, $company, $data['items'] ?? [], $data['document_discount_type'] ?? 'fixed', $data['discount_amount'] ?? '0');
            $invoice = $this->createRecord($tenant, $company, $branch, $customer, $actor, $number, $data, $calculated, null);
            $this->replaceItems($tenant, $company, $invoice, $calculated['items'], null);
            $this->recordStatus($tenant, $company, $invoice, $actor, null, 'draft');
            $this->recordRevision($tenant, $company, $invoice, $actor);
            $this->audit->record($tenant, $actor, 'invoice.created', 'invoices', $invoice, null, ['invoice_number' => $number, 'source_type' => 'direct', 'status' => 'draft']);

            return $invoice->fresh(['items', 'customer', 'branch', 'salesOrder']);
        });
    }

    public function convertSalesOrder(Tenant $tenant, Company $company, ?Branch $branch, SalesOrder $order, User $actor, array $allocations): Invoice
    {
        abort_unless($order->status === 'confirmed', 422, 'Only confirmed Sales Orders can be invoiced.');

        return DB::transaction(function () use ($tenant, $company, $branch, $order, $actor, $allocations): Invoice {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->tenant_id == $tenant->id && $order->company_id == $company->id, 404);
            abort_unless($order->status === 'confirmed', 422, 'Only confirmed Sales Orders can be invoiced.');
            if ($order->branch_id) {
                abort_unless($branch && $order->branch_id == $branch->id, 404, 'Sales Order branch does not match active branch.');
            }
            $existing = Invoice::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('sales_order_id', $order->id)->lockForUpdate()->exists();
            if ($existing && count($allocations) === 0) {
                throw ValidationException::withMessages(['sales_order_id' => 'A full invoice already exists for this Sales Order.']);
            }
            $customer = Customer::query()->whereKey($order->customer_id)->where('tenant_id', $tenant->id)->where('company_id', $company->id)->firstOrFail();
            $allocated = [];
            $calculatedItems = [];
            foreach ($allocations as $allocation) {
                $line = SalesOrderItem::query()->whereKey((int) ($allocation['sales_order_item_id'] ?? 0))->where('sales_order_id', $order->id)->where('tenant_id', $tenant->id)->where('company_id', $company->id)->lockForUpdate()->first();
                if (! $line) {
                    throw ValidationException::withMessages(['allocations' => 'A selected Sales Order line is invalid.']);
                }
                $quantity = $this->decimalValue((string) ($allocation['quantity'] ?? '0'), 4);
                $remaining = $this->decimalValue((string) $line->ordered_quantity, 4) - $this->decimalValue((string) $line->invoiced_quantity, 4);
                if ($quantity <= 0 || $quantity > $remaining) {
                    throw ValidationException::withMessages(['allocations' => 'Allocated quantity exceeds remaining quantity.']);
                }
                $ratio = $remaining > 0 ? $quantity / $remaining : 0;
                $line->forceFill(['invoiced_quantity' => $this->formatDecimal($this->decimalValue((string) $line->invoiced_quantity, 4) + $quantity, 4)])->save();
                $allocated[] = [
                    'sales_order_item_id' => $line->id, 'product_id' => $line->product_id, 'item_code' => $line->item_code, 'description' => $line->description, 'unit' => $line->unit,
                    'quantity' => $this->formatDecimal($quantity, 4), 'unit_price' => (string) $line->unit_price, 'discount_type' => $line->discount_type, 'discount_value' => (string) $line->discount_value,
                    'tax_code_id' => $line->tax_code_id,
                ];
            }
            if ($allocated === []) {
                throw ValidationException::withMessages(['allocations' => 'At least one Sales Order line must be allocated.']);
            }
            $calculated = $this->quotations->calculate($tenant, $company, $allocated, 'fixed', '0');
            $number = $this->allocateNumber($tenant, $company, $branch, 'invoice', 'INV');
            $data = [
                'invoice_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(), 'currency' => $order->currency, 'exchange_rate' => $order->exchange_rate,
                'reference_number' => $order->sales_order_number, 'terms' => $order->payment_terms, 'notes' => $order->customer_notes,
                'document_discount_type' => 'fixed', 'discount_amount' => '0',
            ];
            $invoice = $this->createRecord($tenant, $company, $branch, $customer, $actor, $number, $data, $calculated, $order);
            foreach ($calculated['items'] as $index => $item) {
                $sourceId = $allocated[$index]['sales_order_item_id'] ?? null;
                $this->replaceOneItem($tenant, $company, $invoice, $item, $sourceId, $index);
            }
            $this->recordStatus($tenant, $company, $invoice, $actor, null, 'draft');
            $this->recordRevision($tenant, $company, $invoice, $actor);
            $this->audit->record($tenant, $actor, 'invoice.sales_order_converted', 'invoices', $invoice, null, ['sales_order_id' => $order->id, 'sales_order_number' => $order->sales_order_number, 'invoice_number' => $number]);

            return $invoice->fresh(['items', 'customer', 'branch', 'salesOrder']);
        });
    }

    public function submit(Invoice $invoice, Tenant $tenant, User $actor): Invoice
    {
        abort_unless($invoice->status === 'draft', 422, 'Only draft invoices can be submitted.');

        return DB::transaction(function () use ($invoice, $tenant, $actor): Invoice {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $settings = $this->configuration->setting($tenant, $invoice->company, $invoice->branch, 'invoices', 'approval');
            if (! $settings) {
                $settings = $this->configuration->setting($tenant, $invoice->company, null, 'invoices', 'approval');
            }
            $requires = (bool) ($settings['requires_approval'] ?? false);
            $threshold = (float) ($settings['approval_threshold'] ?? 0);
            $requires = $requires && (float) $invoice->grand_total >= $threshold;
            $from = $invoice->status;
            $invoice->forceFill(['status' => $requires ? 'pending_approval' : 'approved'])->save();
            $company = $tenant->companies()->whereKey($invoice->company_id)->firstOrFail();
            $this->recordStatus($tenant, $company, $invoice, $actor, $from, $invoice->status);
            $this->audit->record($tenant, $actor, 'invoice.submitted', 'invoices', $invoice, ['status' => $from], ['status' => $invoice->status]);

            return $invoice;
        });
    }

    public function approveInvoice(Invoice $invoice, Tenant $tenant, User $actor, ?string $reason = null): Invoice
    {
        abort_unless($this->permissions->allows($actor, $tenant, 'invoices.approve'), 403, 'Not authorized to approve invoices.');

        return DB::transaction(function () use ($invoice, $tenant, $actor, $reason): Invoice {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            abort_unless($invoice->status === 'pending_approval', 422, 'Invoice is not pending approval.');
            $settings = $this->configuration->setting($tenant, $invoice->company, $invoice->branch, 'invoices', 'approval');
            if (! $settings) {
                $settings = $this->configuration->setting($tenant, $invoice->company, null, 'invoices', 'approval');
            }
            $authorized = $settings['authorized_approver_ids'] ?? [];
            if ($authorized !== [] && ! in_array($actor->id, array_map('intval', $authorized), true)) {
                abort(403, 'Not an authorized invoice approver.');
            }
            if (($settings['separation_of_duties'] ?? true) && (int) $invoice->created_by === (int) $actor->id) {
                abort(422, 'An invoice cannot be approved by its creator.');
            }
            abort_unless(! InvoiceApproval::query()->where('invoice_id', $invoice->id)->where('action', 'approved')->exists(), 422, 'Duplicate approval decision.');
            $invoice->forceFill(['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now(), 'rejection_reason' => null])->save();
            InvoiceApproval::query()->create(['tenant_id' => $tenant->id, 'company_id' => $invoice->company_id, 'invoice_id' => $invoice->id, 'actor_id' => $actor->id, 'action' => 'approved', 'reason' => $reason]);
            $company = $tenant->companies()->whereKey($invoice->company_id)->firstOrFail();
            $this->recordStatus($tenant, $company, $invoice, $actor, 'pending_approval', 'approved');
            $this->audit->record($tenant, $actor, 'invoice.approved', 'invoices', $invoice, ['status' => 'pending_approval'], ['status' => 'approved', 'approved_by' => $actor->id]);

            return $invoice;
        });
    }

    public function rejectInvoice(Invoice $invoice, Tenant $tenant, User $actor, string $reason): Invoice
    {
        abort_unless(trim($reason) !== '', 422, 'A rejection reason is required.');
        abort_unless($this->permissions->allows($actor, $tenant, 'invoices.approve'), 403, 'Not authorized to reject invoices.');

        return DB::transaction(function () use ($invoice, $tenant, $actor, $reason): Invoice {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            abort_unless($invoice->status === 'pending_approval', 422, 'Invoice is not pending approval.');
            abort_unless(! InvoiceApproval::query()->where('invoice_id', $invoice->id)->where('action', 'rejected')->exists(), 422, 'Duplicate rejection decision.');
            $invoice->forceFill(['status' => 'cancelled', 'rejected_at' => now(), 'rejection_reason' => $reason, 'cancelled_at' => now(), 'cancellation_reason' => $reason])->save();
            InvoiceApproval::query()->create(['tenant_id' => $tenant->id, 'company_id' => $invoice->company_id, 'invoice_id' => $invoice->id, 'actor_id' => $actor->id, 'action' => 'rejected', 'reason' => $reason]);
            $company = $tenant->companies()->whereKey($invoice->company_id)->firstOrFail();
            $this->recordStatus($tenant, $company, $invoice, $actor, 'pending_approval', 'cancelled');
            $this->audit->record($tenant, $actor, 'invoice.rejected', 'invoices', $invoice, ['status' => 'pending_approval'], ['status' => 'cancelled', 'reason' => $reason]);

            return $invoice;
        });
    }

    public function issue(Invoice $invoice, Tenant $tenant, User $actor): Invoice
    {
        abort_unless($this->permissions->allows($actor, $tenant, 'invoices.issue'), 403, 'Not authorized to issue invoices.');

        return DB::transaction(function () use ($invoice, $tenant, $actor): Invoice {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $settings = $this->configuration->setting($tenant, $invoice->company, $invoice->branch, 'invoices', 'approval');
            if (! $settings) {
                $settings = $this->configuration->setting($tenant, $invoice->company, null, 'invoices', 'approval');
            }
            $requires = (bool) ($settings['requires_approval'] ?? false);
            $threshold = (float) ($settings['approval_threshold'] ?? 0);
            $requires = $requires && (float) $invoice->grand_total >= $threshold;
            abort_unless($requires ? $invoice->status === 'approved' : in_array($invoice->status, ['draft', 'approved'], true), 422, 'Invoice requires approval before issue.');
            $from = $invoice->status;
            $invoice->forceFill(['status' => 'issued', 'issued_at' => now(), 'issued_subtotal' => $invoice->subtotal, 'issued_tax_total' => $invoice->tax_total, 'issued_grand_total' => $invoice->grand_total])->save();
            $company = $tenant->companies()->whereKey($invoice->company_id)->firstOrFail();
            $this->recordStatus($tenant, $company, $invoice, $actor, $from, 'issued');
            $this->audit->record($tenant, $actor, 'invoice.issued', 'invoices', $invoice, ['status' => $from], ['status' => 'issued', 'invoice_number' => $invoice->invoice_number]);

            return $invoice;
        });
    }

    public function recordPayment(Tenant $tenant, Company $company, ?Branch $branch, Customer $customer, User $actor, array $data): CustomerPayment
    {
        abort_unless($this->permissions->allows($actor, $tenant, 'payments.create'), 403, 'Not authorized to record payments.');

        return DB::transaction(function () use ($tenant, $company, $branch, $customer, $actor, $data): CustomerPayment {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $amount = $this->decimalValue((string) $data['amount'], 4);
            abort_unless($amount > 0, 422, 'Payment amount must be positive.');
            $payment = CustomerPayment::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch?->id, 'customer_id' => $customer->id,
                'payment_number' => $this->allocateNumber($tenant, $company, $branch, 'payment', 'PAY'), 'payment_date' => $data['payment_date'],
                'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'bank_reference' => $data['bank_reference'] ?? null,
                'amount' => $this->formatDecimal($amount, 4), 'currency' => strtoupper($data['currency']), 'status' => 'posted', 'notes' => $data['notes'] ?? null, 'created_by' => $actor->id,
            ]);
            $allocated = 0;
            $invoiceIds = [];
            foreach ($data['allocations'] ?? [] as $allocation) {
                if (in_array((int) $allocation['invoice_id'], $invoiceIds, true)) {
                    throw ValidationException::withMessages(['allocations' => 'An invoice cannot be allocated more than once in one payment.']);
                }
                $invoiceIds[] = (int) $allocation['invoice_id'];
                $invoice = Invoice::query()->whereKey((int) $allocation['invoice_id'])->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('customer_id', $customer->id)->lockForUpdate()->first();
                if (! $invoice) {
                    throw ValidationException::withMessages(['allocations' => 'Invoice is invalid.']);
                }
                $allocationAmount = $this->decimalValue((string) $allocation['amount'], 4);
                $outstanding = $this->outstandingScaled($invoice);
                if ($allocationAmount <= 0 || $allocationAmount > $outstanding) {
                    throw ValidationException::withMessages(['allocations' => 'Allocation exceeds invoice outstanding balance.']);
                }
                InvoicePaymentAllocation::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => $this->formatDecimal($allocationAmount, 4)]);
                $allocated += $allocationAmount;
                $invoice->refresh();
                $remaining = $this->outstandingScaled($invoice);
                $invoice->forceFill(['status' => $remaining === 0 ? 'paid' : 'partially_paid'])->save();
            }
            if ($allocated > $amount) {
                throw ValidationException::withMessages(['allocations' => 'Allocations cannot exceed payment amount.']);
            }
            $unallocated = $amount - $allocated;
            if ($unallocated > 0) {
                CustomerPaymentAllocation::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_id' => $customer->id, 'customer_payment_id' => $payment->id, 'amount' => $this->formatDecimal($unallocated, 4), 'allocation_type' => 'advance']);
            }
            $this->audit->record($tenant, $actor, 'payment.recorded', 'payments', $payment, null, ['payment_number' => $payment->payment_number, 'amount' => $payment->amount, 'customer_id' => $customer->id]);

            return $payment->fresh(['allocations', 'advanceAllocations']);
        });
    }

    public function reversePayment(CustomerPayment $payment, Tenant $tenant, User $actor, string $reason): CustomerPayment
    {
        abort_unless(trim($reason) !== '', 422, 'A reversal reason is required.');
        abort_unless($this->permissions->allows($actor, $tenant, 'payments.reverse'), 403, 'Not authorized to reverse payments.');

        return DB::transaction(function () use ($payment, $tenant, $actor, $reason): CustomerPayment {
            $payment = CustomerPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_unless($payment->status === 'posted', 422, 'Payment is already reversed.');
            $payment->forceFill(['status' => 'reversed', 'reversed_at' => now(), 'reversed_by' => $actor->id, 'reversal_reason' => $reason])->save();
            CustomerPaymentAllocation::query()->where('customer_payment_id', $payment->id)->delete();
            foreach ($payment->allocations as $allocation) {
                $invoice = Invoice::query()->whereKey($allocation->invoice_id)->lockForUpdate()->first();
                if ($invoice) {
                    $invoice->refresh();
                    $remaining = $this->outstandingScaled($invoice);
                    $grand = $this->decimalValue((string) ($invoice->issued_grand_total ?? $invoice->grand_total), 4);
                    $credited = $this->decimalValue((string) $invoice->total_credited, 4);
                    $debited = $this->decimalValue((string) ($invoice->total_debited ?? '0'), 4);
                    $status = $remaining === 0 ? 'paid' : ($remaining === $grand - $credited + $debited ? 'issued' : 'partially_paid');
                    $invoice->forceFill(['status' => $status])->save();
                }
            }
            $this->audit->record($tenant, $actor, 'payment.reversed', 'payments', $payment, ['status' => 'posted'], ['status' => 'reversed', 'reason' => $reason]);

            return $payment;
        });
    }

    public function createAdjustment(Invoice $invoice, Tenant $tenant, User $actor, string $type, string $reason, string $amount): InvoiceAdjustment
    {
        abort_unless(in_array($type, ['credit_note', 'debit_note'], true), 422, 'Invalid adjustment type.');
        abort_unless(trim($reason) !== '', 422, 'An adjustment reason is required.');
        $adjustmentAmount = $this->decimalValue($amount, 4);
        abort_unless($adjustmentAmount > 0, 422, 'Adjustment amount must be positive.');

        return DB::transaction(function () use ($invoice, $tenant, $actor, $type, $reason, $adjustmentAmount): InvoiceAdjustment {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $paid = $this->paidScaled($invoice);
            $credited = $this->decimalValue((string) $invoice->total_credited, 4);
            $grand = $this->decimalValue((string) ($invoice->issued_grand_total ?? $invoice->grand_total), 4);
            if ($type === 'credit_note' && $adjustmentAmount > $grand - $credited) {
                throw ValidationException::withMessages(['amount' => 'Credit cannot exceed permitted invoice amount.']);
            }
            $adjustment = InvoiceAdjustment::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $invoice->company_id, 'branch_id' => $invoice->branch_id, 'invoice_id' => $invoice->id,
                'adjustment_type' => $type, 'adjustment_number' => $this->allocateNumber($tenant, $invoice->company, $invoice->branch, $type === 'credit_note' ? 'credit_note' : 'debit_note', $type === 'credit_note' ? 'CN' : 'DN'),
                'amount' => $this->formatDecimal($adjustmentAmount, 4), 'reason' => $reason, 'status' => 'draft', 'created_by' => $actor->id,
            ]);
            $this->audit->record($tenant, $actor, 'invoice.adjustment.created', 'invoices', $invoice, null, ['adjustment_type' => $type, 'amount' => $adjustment->amount]);

            return $adjustment;
        });
    }

    public function submitAdjustment(InvoiceAdjustment $adjustment, Tenant $tenant, User $actor): InvoiceAdjustment
    {
        abort_unless((int) $adjustment->tenant_id === (int) $tenant->id, 404);

        return DB::transaction(function () use ($adjustment, $tenant, $actor): InvoiceAdjustment {
            $adjustment = InvoiceAdjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            abort_unless($adjustment->status === 'draft', 422, 'Only draft adjustments can be submitted.');
            $invoice = Invoice::query()->whereKey($adjustment->invoice_id)->lockForUpdate()->firstOrFail();
            $settings = $this->configuration->setting($tenant, $invoice->company, $invoice->branch, 'invoices', 'adjustment');
            if (! $settings) {
                $settings = $this->configuration->setting($tenant, $invoice->company, null, 'invoices', 'adjustment');
            }
            $requires = (bool) ($settings['requires_approval'] ?? true);
            $adjustment->forceFill(['status' => $requires ? 'pending_approval' : 'approved'])->save();
            $this->audit->record($tenant, $actor, 'invoice.adjustment.submitted', 'invoices', $invoice, ['status' => 'draft'], ['status' => $adjustment->status]);

            return $adjustment;
        });
    }

    public function approveAdjustment(InvoiceAdjustment $adjustment, Tenant $tenant, User $actor, ?string $reason = null): InvoiceAdjustment
    {
        abort_unless((int) $adjustment->tenant_id === (int) $tenant->id, 404);
        abort_unless($this->permissions->allows($actor, $tenant, 'invoices.approve_adjustment'), 403, 'Not authorized to approve adjustments.');

        return DB::transaction(function () use ($adjustment, $tenant, $actor): InvoiceAdjustment {
            $adjustment = InvoiceAdjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            abort_unless($adjustment->status === 'pending_approval', 422, 'Adjustment is not pending approval.');
            if ((int) $adjustment->created_by === (int) $actor->id) {
                abort(422, 'An adjustment cannot be approved by its creator.');
            }
            abort_unless($adjustment->status !== 'posted', 422, 'Adjustment is already posted.');
            $adjustment->forceFill(['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now()])->save();
            $invoice = Invoice::query()->whereKey($adjustment->invoice_id)->lockForUpdate()->firstOrFail();
            $this->audit->record($tenant, $actor, 'invoice.adjustment.approved', 'invoices', $invoice, ['status' => 'pending_approval'], ['status' => 'approved', 'adjustment_id' => $adjustment->id]);

            return $adjustment;
        });
    }

    public function rejectAdjustment(InvoiceAdjustment $adjustment, Tenant $tenant, User $actor, string $reason): InvoiceAdjustment
    {
        abort_unless((int) $adjustment->tenant_id === (int) $tenant->id, 404);
        abort_unless(trim($reason) !== '', 422, 'A rejection reason is required.');
        abort_unless($this->permissions->allows($actor, $tenant, 'invoices.approve_adjustment'), 403, 'Not authorized to reject adjustments.');

        return DB::transaction(function () use ($adjustment, $tenant, $actor, $reason): InvoiceAdjustment {
            $adjustment = InvoiceAdjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            abort_unless($adjustment->status === 'pending_approval', 422, 'Adjustment is not pending approval.');
            $adjustment->forceFill(['status' => 'rejected', 'rejected_by' => $actor->id, 'rejected_at' => now(), 'rejection_reason' => $reason])->save();
            $invoice = Invoice::query()->whereKey($adjustment->invoice_id)->lockForUpdate()->firstOrFail();
            $this->audit->record($tenant, $actor, 'invoice.adjustment.rejected', 'invoices', $invoice, ['status' => 'pending_approval'], ['status' => 'rejected', 'reason' => $reason]);

            return $adjustment;
        });
    }

    public function postAdjustment(InvoiceAdjustment $adjustment, Tenant $tenant, User $actor): InvoiceAdjustment
    {
        abort_unless((int) $adjustment->tenant_id === (int) $tenant->id, 404);
        abort_unless($this->permissions->allows($actor, $tenant, 'invoices.approve_adjustment'), 403, 'Not authorized to post adjustments.');

        return DB::transaction(function () use ($adjustment, $tenant, $actor): InvoiceAdjustment {
            $adjustment = InvoiceAdjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            abort_unless($adjustment->status === 'approved', 422, 'Only approved adjustments can be posted.');
            $invoice = Invoice::query()->whereKey($adjustment->invoice_id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($invoice->status, ['issued', 'partially_paid', 'paid', 'partially_credited', 'credited', 'overdue'], true), 422, 'Invoice is not eligible for adjustments.');
            $amount = $this->decimalValue((string) $adjustment->amount, 4);
            if ($adjustment->adjustment_type === 'credit_note') {
                $credited = $this->decimalValue((string) $invoice->total_credited, 4);
                $grand = $this->decimalValue((string) ($invoice->issued_grand_total ?? $invoice->grand_total), 4);
                abort_unless($credited + $amount <= $grand, 422, 'Credit exceeds invoice total.');
                $invoice->forceFill(['total_credited' => $this->formatDecimal($credited + $amount, 4), 'status' => $credited + $amount >= $grand ? 'credited' : 'partially_credited'])->save();
            } else {
                $debited = $this->decimalValue((string) $invoice->total_debited, 4);
                $invoice->forceFill(['total_debited' => $this->formatDecimal($debited + $amount, 4)])->save();
            }
            $adjustment->forceFill(['status' => 'posted', 'posted_at' => now()])->save();
            $this->audit->record($tenant, $actor, 'invoice.adjustment.posted', 'invoices', $invoice, ['status' => $invoice->status], ['status' => $invoice->status, 'adjustment_type' => $adjustment->adjustment_type, 'amount' => $adjustment->amount]);

            return $adjustment;
        });
    }

    public function cancelAdjustment(InvoiceAdjustment $adjustment, Tenant $tenant, User $actor, string $reason): InvoiceAdjustment
    {
        abort_unless((int) $adjustment->tenant_id === (int) $tenant->id, 404);

        return DB::transaction(function () use ($adjustment, $tenant, $actor, $reason): InvoiceAdjustment {
            $adjustment = InvoiceAdjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($adjustment->status, ['draft', 'pending_approval', 'rejected'], true), 422, 'Adjustment cannot be cancelled.');
            $adjustment->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'rejection_reason' => trim($reason) !== '' ? $reason : $adjustment->rejection_reason])->save();
            $invoice = Invoice::query()->whereKey($adjustment->invoice_id)->lockForUpdate()->firstOrFail();
            $this->audit->record($tenant, $actor, 'invoice.adjustment.cancelled', 'invoices', $invoice, null, ['adjustment_id' => $adjustment->id, 'reason' => $reason]);

            return $adjustment;
        });
    }

    public function cancelInvoice(Invoice $invoice, Tenant $tenant, User $actor, string $reason): Invoice
    {
        abort_unless(trim($reason) !== '', 422, 'A cancellation reason is required.');

        return DB::transaction(function () use ($invoice, $tenant, $actor, $reason): Invoice {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($invoice->status, ['draft', 'issued', 'overdue', 'partially_paid', 'paid'], true), 422, 'Invoice cannot be cancelled.');
            if ($invoice->sales_order_id) {
                foreach ($invoice->items()->whereNotNull('sales_order_item_id')->get() as $item) {
                    $line = SalesOrderItem::query()->whereKey($item->sales_order_item_id)->lockForUpdate()->first();
                    if ($line) {
                        $quantity = $this->decimalValue((string) $item->quantity, 4);
                        $invoiced = $this->decimalValue((string) $line->invoiced_quantity, 4);
                        $line->forceFill(['invoiced_quantity' => $this->formatDecimal(max(0, $invoiced - $quantity), 4)])->save();
                    }
                }
            }
            $from = $invoice->status;
            $invoice->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => $reason])->save();
            $company = $tenant->companies()->whereKey($invoice->company_id)->firstOrFail();
            $this->recordStatus($tenant, $company, $invoice, $actor, $from, 'cancelled');
            $this->audit->record($tenant, $actor, 'invoice.cancelled', 'invoices', $invoice, ['status' => $from], ['status' => 'cancelled', 'reason' => $reason]);

            return $invoice;
        });
    }

    private function createRecord(Tenant $tenant, Company $company, ?Branch $branch, Customer $customer, User $actor, string $number, array $data, array $calculated, ?SalesOrder $order): Invoice
    {
        return Invoice::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch?->id, 'customer_id' => $customer->id, 'sales_order_id' => $order?->id,
            'source_type' => $order ? 'sales_order' : 'direct', 'invoice_number' => $number, 'reference_number' => $data['reference_number'] ?? $order?->sales_order_number,
            'terms' => $data['terms'] ?? null, 'notes' => $data['notes'] ?? null, 'invoice_date' => $data['invoice_date'], 'due_date' => $data['due_date'],
            'currency' => strtoupper($data['currency']), 'exchange_rate' => $data['exchange_rate'] ?? '1', 'subtotal' => $calculated['subtotal'],
            'document_discount' => $calculated['document_discount'], 'document_discount_type' => $data['document_discount_type'] ?? 'fixed', 'tax_total' => $calculated['tax_total'], 'grand_total' => $calculated['grand_total'],
            'issued_subtotal' => null, 'issued_tax_total' => null, 'issued_grand_total' => null, 'status' => 'draft', 'revision_number' => 1, 'created_by' => $actor->id,
            'customer_snapshot' => ['name' => $customer->name, 'legal_name' => $customer->legal_name, 'email' => $customer->email, 'telephone' => $customer->telephone, 'tax_registration_number' => $customer->tax_registration_number],
            'company_snapshot' => ['name' => $company->name, 'legal_name' => $company->legal_name, 'registration_number' => $company->registration_number, 'vat_registration_number' => $company->vat_registration_number],
            'branch_snapshot' => $branch ? $branch->only(['branch_code', 'branch_name', 'address', 'contact_number', 'email']) : null, 'document_settings_snapshot' => $this->configuration->setting($tenant, $company, $branch, 'documents', 'documents'),
        ]);
    }

    private function replaceItems(Tenant $tenant, Company $company, Invoice $invoice, array $items, ?SalesOrder $order): void
    {
        foreach ($items as $index => $item) {
            $this->replaceOneItem($tenant, $company, $invoice, $item, null, $index);
        }
    }

    private function replaceOneItem(Tenant $tenant, Company $company, Invoice $invoice, array $item, ?int $sourceId, int $index): void
    {
        InvoiceItem::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'invoice_id' => $invoice->id, 'sales_order_item_id' => $sourceId,
            'product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null, 'item_code' => $item['item_code'] ?? null, 'description' => $item['description'],
            'unit' => $item['unit'] ?? 'unit', 'quantity' => $item['quantity'], 'unit_price' => $item['unit_price'], 'discount_type' => $item['discount_type'] ?? 'fixed',
            'discount_value' => $item['discount_value'] ?? '0', 'discount_amount' => $item['discount_amount'], 'tax_code_id' => $item['tax_code_id'],
            'tax_rate_snapshot' => $item['tax_rate_snapshot'], 'tax_method_snapshot' => $item['tax_method_snapshot'], 'tax_amount' => $item['tax_amount'],
            'line_subtotal' => $item['line_subtotal'], 'line_total' => $item['line_total'], 'display_order' => $index,
        ]);
    }

    private function recordRevision(Tenant $tenant, Company $company, Invoice $invoice, User $actor): void
    {
        InvoiceRevision::query()->updateOrCreate(['invoice_id' => $invoice->id, 'revision_number' => $invoice->revision_number], [
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'created_by' => $actor->id, 'snapshot' => [
                'header' => $invoice->only(['invoice_number', 'reference_number', 'invoice_date', 'due_date', 'currency', 'exchange_rate', 'subtotal', 'tax_total', 'grand_total', 'status', 'revision_number']),
                'items' => $invoice->items()->get()->map(fn ($item) => $item->only(['sales_order_item_id', 'item_code', 'description', 'unit', 'quantity', 'unit_price', 'discount_amount', 'tax_rate_snapshot', 'tax_method_snapshot', 'tax_amount', 'line_subtotal', 'line_total']))->all(),
            ],
        ]);
    }

    private function recordStatus(Tenant $tenant, Company $company, Invoice $invoice, User $actor, ?string $from, string $to): void
    {
        InvoiceStatusHistory::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'invoice_id' => $invoice->id, 'actor_id' => $actor->id, 'from_status' => $from, 'to_status' => $to]);
    }

    private function allocateNumber(Tenant $tenant, Company $company, ?Branch $branch, string $documentType, string $fallbackPrefix): string
    {
        $sequence = DocumentNumberSequence::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)
            ->where(function ($q) use ($branch) {
                $q->whereNull('branch_id');
                if ($branch) {
                    $q->orWhere('branch_id', $branch->id);
                }
            })
            ->where('document_type', $documentType)->orderByRaw('branch_id IS NULL')->first();
        if (! $sequence) {
            $sequence = DocumentNumberSequence::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch?->id, 'document_type' => $documentType, 'prefix' => $fallbackPrefix, 'use_financial_year' => true, 'padding' => 5, 'reset_policy' => 'never', 'period_key' => 'never', 'last_number' => 0, 'separator' => '-']);
        }

        return $this->configuration->allocateDocumentNumber($sequence);
    }

    private function paidScaled(Invoice $invoice): int
    {
        $sum = $invoice->allocations()->whereHas('payment', fn ($q) => $q->where('status', 'posted'))->sum('amount');

        return $this->decimalValue((string) $sum, 4);
    }

    private function outstandingScaled(Invoice $invoice): int
    {
        $grand = $this->decimalValue((string) ($invoice->issued_grand_total ?? $invoice->grand_total), 4);
        $credited = $this->decimalValue((string) $invoice->total_credited, 4);
        $debited = $this->decimalValue((string) ($invoice->total_debited ?? '0'), 4);

        return max(0, $grand - $credited + $debited - $this->paidScaled($invoice));
    }

    private function decimalValue(string $value, int $scale): int
    {
        $value = trim($value);
        if ($value === '') {
            $value = '0';
        }
        if (! preg_match('/^(?:\d+)(?:\.\d+)?$/', $value)) {
            throw ValidationException::withMessages(['amount' => 'Invalid decimal value: '.$value]);
        }
        [$whole,$fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, $scale), $scale, '0');

        return ((int) $whole * (10 ** $scale)) + (int) $fraction;
    }

    private function formatDecimal(int $value, int $scale): string
    {
        $factor = 10 ** $scale;
        $whole = intdiv($value, $factor);
        $fraction = str_pad((string) abs($value % $factor), $scale, '0', STR_PAD_LEFT);

        return $whole.'.'.$fraction;
    }
}
