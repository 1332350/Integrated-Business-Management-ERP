<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentNumberSequence;
use App\Models\Quotation;
use App\Models\QuotationConversionHistory;
use App\Models\SalesOrder;
use App\Models\SalesOrderApproval;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderRevision;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SalesOrderService
{
    public function __construct(
        private readonly QuotationService $quotations,
        private readonly SystemConfigurationService $configuration,
        private readonly PermissionService $permissions,
        private readonly AuditService $audit,
    ) {}

    public function createDirect(Tenant $tenant, Company $company, ?Branch $branch, Customer $customer, User $actor, array $data): SalesOrder
    {
        return DB::transaction(function () use ($tenant, $company, $branch, $customer, $actor, $data): SalesOrder {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $number = $this->allocateNumber($tenant, $company, $branch);
            $calculated = $this->quotations->calculate($tenant, $company, $data['items'] ?? [], $data['document_discount_type'] ?? 'fixed', $data['discount_amount'] ?? '0');
            $order = $this->createRecord($tenant, $company, $branch, $customer, $actor, $number, $data, $calculated, null);
            $this->replaceItems($tenant, $company, $order, $calculated['items']);
            $this->recordRevision($tenant, $company, $order, $actor);
            $this->audit->record($tenant, $actor, 'sales_order.created', 'sales_orders', $order, null, ['sales_order_number' => $number, 'source_type' => 'direct', 'status' => 'draft']);

            return $order->fresh(['items', 'customer', 'branch', 'sourceQuotation']);
        });
    }

    public function convertFromQuotation(Tenant $tenant, Company $company, ?Branch $branch, Quotation $quotation, User $actor): SalesOrder
    {
        abort_unless($quotation->status === 'accepted', 422, 'Only accepted quotations can be converted.');

        return DB::transaction(function () use ($tenant, $company, $branch, $quotation, $actor): SalesOrder {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            abort_unless($quotation->tenant_id == $tenant->id && $quotation->company_id == $company->id, 404);
            abort_unless($quotation->status === 'accepted', 422, 'Only accepted quotations can be converted.');
            if ($quotation->branch_id) {
                abort_unless($branch && $quotation->branch_id == $branch->id, 404, 'The quotation branch does not match the active branch.');
            }
            $history = QuotationConversionHistory::query()
                ->where('tenant_id', $tenant->id)->where('company_id', $company->id)
                ->where('quotation_id', $quotation->id)->where('target_module', 'sales_order')
                ->lockForUpdate()->first();
            abort_unless($history, 422, 'The quotation conversion has not been prepared.');
            if ($history->target_id) {
                $existing = SalesOrder::query()->whereKey($history->target_id)->where('tenant_id', $tenant->id)->where('company_id', $company->id)->first();
                if ($existing) {
                    return $existing;
                }
                abort(422, 'The existing conversion target is unavailable.');
            }
            $customer = Customer::query()->whereKey($quotation->customer_id)->where('tenant_id', $tenant->id)->where('company_id', $company->id)->firstOrFail();
            $number = $this->allocateNumber($tenant, $company, $branch ?? $quotation->branch);
            $data = [
                'source_type' => 'quotation',
                'customer_reference' => $quotation->reference_number,
                'subject' => $quotation->subject,
                'description' => $quotation->description,
                'order_date' => $quotation->quotation_date?->toDateString() ?? now()->toDateString(),
                'currency' => $quotation->currency,
                'exchange_rate' => $quotation->exchange_rate,
                'payment_terms' => $quotation->payment_terms,
                'delivery_terms' => $quotation->delivery_terms,
                'internal_notes' => $quotation->internal_notes,
                'customer_notes' => $quotation->customer_notes,
                'document_discount_type' => $quotation->document_discount_type,
                'document_discount' => $quotation->discount_amount,
            ];
            $order = SalesOrder::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $quotation->branch_id,
                'customer_id' => $customer->id, 'source_quotation_id' => $quotation->id, 'source_type' => 'quotation',
                'sales_order_number' => $number, 'customer_reference' => $quotation->reference_number, 'subject' => $quotation->subject,
                'description' => $quotation->description, 'order_date' => now()->toDateString(), 'currency' => $quotation->currency,
                'exchange_rate' => $quotation->exchange_rate, 'billing_address_snapshot' => $customer->addresses()->where('address_type', 'billing')->latest()->first()?->toArray(),
                'delivery_address_snapshot' => $customer->addresses()->where('address_type', 'delivery')->latest()->first()?->toArray(),
                'contact_snapshot' => $customer->contacts()->where('is_primary', true)->first()?->toArray(),
                'payment_terms' => $quotation->payment_terms, 'delivery_terms' => $quotation->delivery_terms,
                'internal_notes' => $quotation->internal_notes, 'customer_notes' => $quotation->customer_notes,
                'document_discount' => $quotation->discount_amount, 'document_discount_type' => $quotation->document_discount_type,
                'subtotal' => $quotation->issued_subtotal ?? $quotation->subtotal,
                'line_discount_total' => 0, 'tax_total' => $quotation->issued_tax_total ?? $quotation->tax_total,
                'grand_total' => $quotation->issued_grand_total ?? $quotation->grand_total,
                'issued_subtotal' => $quotation->issued_subtotal ?? $quotation->subtotal,
                'issued_tax_total' => $quotation->issued_tax_total ?? $quotation->tax_total,
                'issued_grand_total' => $quotation->issued_grand_total ?? $quotation->grand_total,
                'status' => 'draft', 'revision_number' => 1, 'created_by' => $actor->id,
                'customer_snapshot' => $quotation->customer_snapshot, 'company_snapshot' => $quotation->company_snapshot,
                'branch_snapshot' => $quotation->branch_snapshot, 'document_settings_snapshot' => $quotation->document_settings_snapshot,
            ]);
            foreach ($quotation->items as $index => $item) {
                SalesOrderItem::query()->create([
                    'tenant_id' => $tenant->id, 'company_id' => $company->id, 'sales_order_id' => $order->id,
                    'product_id' => $item->product_id, 'item_code' => $item->item_code, 'description' => $item->description,
                    'unit' => $item->unit, 'ordered_quantity' => $item->quantity, 'unit_price' => $item->unit_price,
                    'discount_type' => $item->discount_type, 'discount_value' => $item->discount_value, 'discount_amount' => $item->discount_amount,
                    'tax_code_id' => $item->tax_code_id, 'tax_rate_snapshot' => $item->tax_rate_snapshot,
                    'tax_method_snapshot' => $item->tax_method_snapshot, 'tax_amount' => $item->tax_amount,
                    'line_subtotal' => $item->line_subtotal, 'line_total' => $item->line_total, 'display_order' => $index,
                ]);
            }
            $history->forceFill(['target_id' => $order->id, 'status' => 'converted'])->save();
            $this->recordRevision($tenant, $company, $order, $actor);
            $this->audit->record($tenant, $actor, 'sales_order.converted', 'sales_orders', $order, null, ['source_quotation_id' => $quotation->id, 'source_quotation_number' => $quotation->quotation_number, 'status' => 'draft']);

            return $order->fresh(['items', 'customer', 'branch', 'sourceQuotation']);
        });
    }

    public function update(SalesOrder $order, Tenant $tenant, Company $company, ?Branch $branch, User $actor, array $data): SalesOrder
    {
        abort_unless($order->status === 'draft', 422, 'Only draft Sales Orders can be edited.');

        return DB::transaction(function () use ($order, $tenant, $company, $actor, $data): SalesOrder {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'draft', 422, 'Only draft Sales Orders can be edited.');
            $calculated = $this->quotations->calculate($tenant, $company, $data['items'] ?? [], $data['document_discount_type'] ?? 'fixed', $data['discount_amount'] ?? '0');
            $old = $order->only(['customer_reference', 'subject', 'order_date', 'requested_delivery_date', 'currency', 'grand_total', 'status']);
            $order->fill([
                'customer_reference' => $data['customer_reference'] ?? null, 'subject' => $data['subject'] ?? null, 'description' => $data['description'] ?? null,
                'order_date' => $data['order_date'], 'requested_delivery_date' => $data['requested_delivery_date'] ?? null,
                'expected_delivery_date' => $data['expected_delivery_date'] ?? null, 'currency' => strtoupper($data['currency']),
                'exchange_rate' => $data['exchange_rate'] ?? '1', 'payment_terms' => $data['payment_terms'] ?? null,
                'delivery_terms' => $data['delivery_terms'] ?? null, 'delivery_instructions' => $data['delivery_instructions'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null, 'customer_notes' => $data['customer_notes'] ?? null,
                'document_discount' => $calculated['document_discount'], 'document_discount_type' => $data['document_discount_type'] ?? 'fixed',
                'subtotal' => $calculated['subtotal'], 'tax_total' => $calculated['tax_total'], 'grand_total' => $calculated['grand_total'],
            ])->save();
            $this->replaceItems($tenant, $company, $order, $calculated['items']);
            $this->recordRevision($tenant, $company, $order, $actor);
            $this->audit->record($tenant, $actor, 'sales_order.updated', 'sales_orders', $order, $old, $order->only(array_keys($old)));

            return $order->fresh(['items', 'customer', 'branch', 'sourceQuotation']);
        });
    }

    public function submit(SalesOrder $order, Tenant $tenant, User $actor): SalesOrder
    {
        abort_unless($order->status === 'draft', 422, 'Only draft Sales Orders can be submitted.');

        return DB::transaction(function () use ($order, $tenant, $actor): SalesOrder {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $settings = $this->configuration->setting($tenant, $order->company, $order->branch, 'sales_orders', 'approval');
            if (! $settings) {
                $settings = $this->configuration->setting($tenant, $order->company, null, 'sales_orders', 'approval');
            }
            $requires = (bool) ($settings['requires_approval'] ?? false);
            $threshold = (float) ($settings['approval_threshold'] ?? 0);
            $requires = $requires && (float) $order->grand_total >= $threshold;
            $old = $order->status;
            $order->forceFill(['status' => $requires ? 'pending_approval' : 'approved', 'issued_subtotal' => $order->subtotal, 'issued_tax_total' => $order->tax_total, 'issued_grand_total' => $order->grand_total])->save();
            $this->audit->record($tenant, $actor, 'sales_order.submitted', 'sales_orders', $order, ['status' => $old], ['status' => $order->status]);

            return $order;
        });
    }

    public function approve(SalesOrder $order, Tenant $tenant, User $actor, ?string $reason = null): SalesOrder
    {
        abort_unless($this->permissions->allows($actor, $tenant, 'sales_orders.approve'), 403, 'Not authorized to approve Sales Orders.');

        return DB::transaction(function () use ($order, $tenant, $actor, $reason): SalesOrder {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'pending_approval', 422, 'Sales Order is not pending approval.');
            $settings = $this->configuration->setting($tenant, $order->company, $order->branch, 'sales_orders', 'approval');
            if (! $settings) {
                $settings = $this->configuration->setting($tenant, $order->company, null, 'sales_orders', 'approval');
            }
            $authorized = $settings['authorized_approver_ids'] ?? [];
            if ($authorized !== [] && ! in_array($actor->id, array_map('intval', $authorized), true)) {
                abort(403, 'Not an authorized approver.');
            }
            if (($settings['separation_of_duties'] ?? true) && (int) $order->created_by == (int) $actor->id) {
                abort(422, 'A Sales Order cannot be approved by its creator.');
            }
            abort_unless(! SalesOrderApproval::query()->where('sales_order_id', $order->id)->where('action', 'approved')->exists(), 422, 'Duplicate approval decision.');
            $old = $order->status;
            $order->forceFill(['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now()])->save();
            SalesOrderApproval::query()->create(['tenant_id' => $tenant->id, 'company_id' => $order->company_id, 'sales_order_id' => $order->id, 'actor_id' => $actor->id, 'action' => 'approved', 'reason' => $reason]);
            $this->audit->record($tenant, $actor, 'sales_order.approved', 'sales_orders', $order, ['status' => $old], ['status' => 'approved', 'approved_by' => $actor->id]);

            return $order;
        });
    }

    public function reject(SalesOrder $order, Tenant $tenant, User $actor, string $reason): SalesOrder
    {
        abort_unless(trim($reason) !== '', 422, 'A rejection reason is required.');
        abort_unless($this->permissions->allows($actor, $tenant, 'sales_orders.approve'), 403, 'Not authorized to reject Sales Orders.');

        return DB::transaction(function () use ($order, $tenant, $actor, $reason): SalesOrder {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'pending_approval', 422, 'Sales Order is not pending approval.');
            abort_unless(! SalesOrderApproval::query()->where('sales_order_id', $order->id)->where('action', 'rejected')->exists(), 422, 'Duplicate rejection decision.');
            $old = $order->status;
            $order->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => $reason])->save();
            SalesOrderApproval::query()->create(['tenant_id' => $tenant->id, 'company_id' => $order->company_id, 'sales_order_id' => $order->id, 'actor_id' => $actor->id, 'action' => 'rejected', 'reason' => $reason]);
            $this->audit->record($tenant, $actor, 'sales_order.rejected', 'sales_orders', $order, ['status' => $old], ['status' => 'cancelled', 'reason' => $reason]);

            return $order;
        });
    }

    public function transition(SalesOrder $order, Tenant $tenant, User $actor, string $action, ?string $reason = null): SalesOrder
    {
        $permission = match ($action) {
            'confirm' => 'sales_orders.confirm','cancel' => 'sales_orders.cancel','close' => 'sales_orders.close','amend' => 'sales_orders.amend',default => null
        };
        abort_unless($permission && $this->permissions->allows($actor, $tenant, $permission), 403, 'Not authorized for this Sales Order action.');

        return DB::transaction(function () use ($order, $tenant, $actor, $action, $reason): SalesOrder {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $allowed = match ($action) {
                'confirm' => $order->status === 'approved','cancel' => in_array($order->status, ['draft', 'pending_approval', 'approved', 'confirmed'], true),'close' => in_array($order->status, ['confirmed', 'fulfilled'], true),'amend' => in_array($order->status, ['confirmed', 'approved'], true),default => false
            };
            abort_unless($allowed, 422, 'This status transition is not allowed.');
            if (in_array($action, ['cancel', 'close'], true) && $action === 'cancel') {
                abort_unless(trim((string) $reason) !== '', 422, 'A cancellation reason is required.');
            }
            $old = $order->status;
            $attributes = ['status' => match ($action) {
                'confirm' => 'confirmed','cancel' => 'cancelled','close' => 'closed','amend' => $order->status
            }];
            if ($action === 'confirm') {
                $attributes['confirmed_by'] = $actor->id;
                $attributes['confirmed_at'] = now();
            }
            if ($action === 'cancel') {
                $attributes['cancellation_reason'] = $reason;
                $attributes['cancelled_at'] = now();
            }
            if ($action === 'close') {
                $attributes['closed_at'] = now();
            }
            $order->forceFill($attributes)->save();
            $event = match ($action) {
                'confirm' => 'sales_order.confirmed','cancel' => 'sales_order.cancelled','close' => 'sales_order.closed','amend' => 'sales_order.amend_requested'
            };
            $this->audit->record($tenant, $actor, $event, 'sales_orders', $order, ['status' => $old], array_filter(['status' => $order->status, 'reason' => $reason]));

            return $order;
        });
    }

    public function amend(SalesOrder $order, Tenant $tenant, Company $company, ?Branch $branch, User $actor, array $data): SalesOrder
    {
        abort_unless($this->permissions->allows($actor, $tenant, 'sales_orders.amend'), 403, 'Not authorized to amend Sales Orders.');
        abort_unless(in_array($order->status, ['approved', 'confirmed'], true), 422, 'Only approved or confirmed Sales Orders can be amended.');

        return DB::transaction(function () use ($order, $tenant, $company, $actor, $data): SalesOrder {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($order->status, ['approved', 'confirmed'], true), 422, 'Only approved or confirmed Sales Orders can be amended.');
            $calculated = $this->quotations->calculate($tenant, $company, $data['items'] ?? [], $data['document_discount_type'] ?? 'fixed', $data['discount_amount'] ?? '0');
            $order->fill([
                'customer_reference' => $data['customer_reference'] ?? null, 'subject' => $data['subject'] ?? null, 'description' => $data['description'] ?? null,
                'requested_delivery_date' => $data['requested_delivery_date'] ?? null, 'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
                'delivery_instructions' => $data['delivery_instructions'] ?? null, 'customer_notes' => $data['customer_notes'] ?? null,
                'document_discount' => $calculated['document_discount'], 'document_discount_type' => $data['document_discount_type'] ?? 'fixed',
                'subtotal' => $calculated['subtotal'], 'tax_total' => $calculated['tax_total'], 'grand_total' => $calculated['grand_total'],
            ])->save();
            $order->increment('revision_number');
            $order->refresh();
            $this->replaceItems($tenant, $company, $order, $calculated['items']);
            $this->recordRevision($tenant, $company, $order, $actor);
            $this->audit->record($tenant, $actor, 'sales_order.amended', 'sales_orders', $order, null, ['revision_number' => $order->revision_number]);

            return $order;
        });
    }

    private function createRecord(Tenant $tenant, Company $company, ?Branch $branch, Customer $customer, User $actor, string $number, array $data, array $calculated, ?Quotation $source): SalesOrder
    {
        return SalesOrder::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch?->id, 'customer_id' => $customer->id,
            'source_quotation_id' => $source?->id, 'source_type' => $source ? 'quotation' : 'direct', 'sales_order_number' => $number,
            'customer_reference' => $data['customer_reference'] ?? null, 'subject' => $data['subject'] ?? null, 'description' => $data['description'] ?? null,
            'order_date' => $data['order_date'], 'requested_delivery_date' => $data['requested_delivery_date'] ?? null, 'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
            'currency' => strtoupper($data['currency']), 'exchange_rate' => $data['exchange_rate'] ?? '1',
            'billing_address_snapshot' => $data['billing_address_snapshot'] ?? null, 'delivery_address_snapshot' => $data['delivery_address_snapshot'] ?? null, 'contact_snapshot' => $data['contact_snapshot'] ?? null,
            'payment_terms' => $data['payment_terms'] ?? null, 'delivery_terms' => $data['delivery_terms'] ?? null, 'delivery_instructions' => $data['delivery_instructions'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null, 'customer_notes' => $data['customer_notes'] ?? null,
            'document_discount' => $calculated['document_discount'], 'document_discount_type' => $data['document_discount_type'] ?? 'fixed',
            'subtotal' => $calculated['subtotal'], 'tax_total' => $calculated['tax_total'], 'grand_total' => $calculated['grand_total'],
            'issued_subtotal' => $calculated['subtotal'], 'issued_tax_total' => $calculated['tax_total'], 'issued_grand_total' => $calculated['grand_total'],
            'status' => 'draft', 'revision_number' => 1, 'created_by' => $actor->id,
            'customer_snapshot' => ['name' => $customer->name, 'legal_name' => $customer->legal_name, 'email' => $customer->email, 'telephone' => $customer->telephone, 'tax_registration_number' => $customer->tax_registration_number],
            'company_snapshot' => ['name' => $company->name, 'legal_name' => $company->legal_name, 'registration_number' => $company->registration_number, 'vat_registration_number' => $company->vat_registration_number],
            'branch_snapshot' => $branch ? $branch->only(['branch_code', 'branch_name', 'address', 'contact_number', 'email']) : null,
            'document_settings_snapshot' => $this->configuration->setting($tenant, $company, $branch, 'documents', 'documents'),
        ]);
    }

    private function replaceItems(Tenant $tenant, Company $company, SalesOrder $order, array $items): void
    {
        $order->items()->delete();
        foreach ($items as $index => $item) {
            SalesOrderItem::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $company->id, 'sales_order_id' => $order->id,
                'product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null, 'item_code' => $item['item_code'] ?? null,
                'description' => $item['description'], 'unit' => $item['unit'] ?? 'unit', 'ordered_quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'], 'discount_type' => $item['discount_type'] ?? 'fixed', 'discount_value' => $item['discount_value'] ?? '0',
                'discount_amount' => $item['discount_amount'], 'tax_code_id' => $item['tax_code_id'],
                'tax_rate_snapshot' => $item['tax_rate_snapshot'], 'tax_method_snapshot' => $item['tax_method_snapshot'],
                'tax_amount' => $item['tax_amount'], 'line_subtotal' => $item['line_subtotal'], 'line_total' => $item['line_total'], 'display_order' => $index,
            ]);
        }
    }

    private function recordRevision(Tenant $tenant, Company $company, SalesOrder $order, User $actor): void
    {
        SalesOrderRevision::query()->updateOrCreate(
            ['sales_order_id' => $order->id, 'revision_number' => $order->revision_number],
            [
                'tenant_id' => $tenant->id, 'company_id' => $company->id, 'modified_by' => $actor->id,
                'snapshot' => [
                    'header' => $order->only(['sales_order_number', 'source_quotation_id', 'source_type', 'customer_reference', 'subject', 'description', 'order_date', 'requested_delivery_date', 'expected_delivery_date', 'currency', 'exchange_rate', 'subtotal', 'tax_total', 'grand_total', 'status', 'revision_number']),
                    'items' => $order->items()->get()->map(fn ($item) => $item->only(['item_code', 'description', 'unit', 'ordered_quantity', 'unit_price', 'discount_type', 'discount_value', 'discount_amount', 'tax_code_id', 'tax_rate_snapshot', 'tax_method_snapshot', 'tax_amount', 'line_subtotal', 'line_total', 'display_order']))->all(),
                ],
            ],
        );
    }

    private function allocateNumber(Tenant $tenant, Company $company, ?Branch $branch): string
    {
        $sequence = DocumentNumberSequence::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)
            ->where(function ($q) use ($branch) {
                $q->whereNull('branch_id');
                if ($branch) {
                    $q->orWhere('branch_id', $branch->id);
                }
            })
            ->where('document_type', 'sales_order')->orderByRaw('branch_id IS NULL')->first();
        if (! $sequence) {
            $sequence = DocumentNumberSequence::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch?->id, 'document_type' => 'sales_order',
                'prefix' => 'SO', 'use_financial_year' => true, 'padding' => 5, 'reset_policy' => 'never', 'period_key' => 'never', 'last_number' => 0, 'separator' => '-',
            ]);
        }

        return $this->configuration->allocateDocumentNumber($sequence);
    }
}
