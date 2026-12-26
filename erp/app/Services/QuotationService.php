<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentNumberSequence;
use App\Models\FinancialSetting;
use App\Models\Quotation;
use App\Models\QuotationApproval;
use App\Models\QuotationConversionHistory;
use App\Models\QuotationItem;
use App\Models\QuotationRevision;
use App\Models\TaxCode;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuotationService
{
    public function __construct(
        private readonly SystemConfigurationService $configuration,
        private readonly AuditService $audit,
        private readonly PermissionService $permissions,
    ) {}

    public function create(Tenant $tenant, Company $company, ?Branch $branch, Customer $customer, User $actor, array $data): Quotation
    {
        return DB::transaction(function () use ($tenant, $company, $branch, $customer, $actor, $data): Quotation {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $sequence = DocumentNumberSequence::query()
                ->where('tenant_id', $tenant->id)
                ->where('company_id', $company->id)
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id');
                    if ($branch) {
                        $query->orWhere('branch_id', $branch->id);
                    }
                })
                ->where('document_type', 'quotation')
                ->orderByRaw('branch_id IS NULL')
                ->first();

            if (! $sequence) {
                $sequence = DocumentNumberSequence::query()->create([
                    'tenant_id' => $tenant->id,
                    'company_id' => $company->id,
                    'branch_id' => $branch?->id,
                    'document_type' => 'quotation',
                    'prefix' => 'QUO',
                    'use_financial_year' => true,
                    'padding' => 5,
                    'reset_policy' => 'never',
                    'period_key' => 'never',
                    'last_number' => 0,
                    'separator' => '-',
                ]);
            }
            $number = $this->configuration->allocateDocumentNumber($sequence);
            $calculated = $this->calculate($tenant, $company, $data['items'] ?? [], $data['document_discount_type'] ?? 'fixed', $data['discount_amount'] ?? '0');

            $quotation = Quotation::query()->create([
                'tenant_id' => $tenant->id,
                'company_id' => $company->id,
                'branch_id' => $branch?->id,
                'customer_id' => $customer->id,
                'quotation_number' => $number,
                'reference_number' => $data['reference_number'] ?? null,
                'subject' => $data['subject'] ?? null,
                'description' => $data['description'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'delivery_terms' => $data['delivery_terms'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
                'customer_notes' => $data['customer_notes'] ?? null,
                'quotation_date' => $data['quotation_date'],
                'valid_until' => $data['valid_until'],
                'currency' => strtoupper($data['currency']),
                'exchange_rate' => $data['exchange_rate'] ?? '1',
                'document_discount_type' => $data['document_discount_type'] ?? 'fixed',
                'discount_amount' => $calculated['document_discount'],
                'subtotal' => $calculated['subtotal'],
                'tax_total' => $calculated['tax_total'],
                'grand_total' => $calculated['grand_total'],
                'status' => 'draft',
                'revision_number' => 1,
                'created_by' => $actor->id,
                'customer_snapshot' => [
                    'name' => $customer->name,
                    'legal_name' => $customer->legal_name,
                    'registration_number' => $customer->registration_number,
                    'tax_registration_number' => $customer->tax_registration_number,
                    'email' => $customer->email,
                    'telephone' => $customer->telephone,
                    'mobile' => $customer->mobile,
                ],
                'company_snapshot' => [
                    'name' => $company->name,
                    'legal_name' => $company->legal_name,
                    'registration_number' => $company->registration_number,
                    'vat_registration_number' => $company->vat_registration_number,
                    'address' => $company->address,
                    'telephone' => $company->telephone,
                    'email' => $company->email,
                ],
                'branch_snapshot' => $branch ? $branch->only(['branch_code', 'branch_name', 'address', 'contact_number', 'email']) : null,
                'document_settings_snapshot' => $this->configuration->setting($tenant, $company, $branch, 'documents', 'documents'),
            ]);
            $this->replaceItems($tenant, $company, $quotation, $calculated['items']);
            $this->recordRevision($tenant, $company, $quotation, $actor);
            $this->audit->record($tenant, $actor, 'quotation.created', 'quotations', $quotation, null, [
                'quotation_number' => $quotation->quotation_number,
                'customer_id' => $customer->id,
                'branch_id' => $branch?->id,
                'status' => 'draft',
            ]);

            return $quotation->fresh(['items', 'customer', 'branch']);
        });
    }

    public function update(Quotation $quotation, Tenant $tenant, Company $company, ?Branch $branch, User $actor, array $data): Quotation
    {
        abort_unless($quotation->status === 'draft', 422, 'Only draft quotations can be edited.');

        return DB::transaction(function () use ($quotation, $tenant, $company, $actor, $data): Quotation {
            Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            $old = $quotation->only(['reference_number', 'subject', 'description', 'quotation_date', 'valid_until', 'currency', 'grand_total', 'status']);
            $calculated = $this->calculate($tenant, $company, $data['items'] ?? [], $data['document_discount_type'] ?? 'fixed', $data['discount_amount'] ?? '0');
            $quotation->fill([
                'reference_number' => $data['reference_number'] ?? null,
                'subject' => $data['subject'] ?? null,
                'description' => $data['description'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'delivery_terms' => $data['delivery_terms'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
                'customer_notes' => $data['customer_notes'] ?? null,
                'quotation_date' => $data['quotation_date'],
                'valid_until' => $data['valid_until'],
                'currency' => strtoupper($data['currency']),
                'exchange_rate' => $data['exchange_rate'] ?? '1',
                'document_discount_type' => $data['document_discount_type'] ?? 'fixed',
                'discount_amount' => $calculated['document_discount'],
                'subtotal' => $calculated['subtotal'],
                'tax_total' => $calculated['tax_total'],
                'grand_total' => $calculated['grand_total'],
            ])->save();
            $this->replaceItems($tenant, $company, $quotation, $calculated['items']);
            $this->recordRevision($tenant, $company, $quotation, $actor);
            $this->audit->record($tenant, $actor, 'quotation.updated', 'quotations', $quotation, $old, $quotation->only(array_keys($old)));

            return $quotation->fresh(['items', 'customer', 'branch']);
        });
    }

    public function submit(Quotation $quotation, Tenant $tenant, User $actor): Quotation
    {
        abort_unless($quotation->status === 'draft', 422, 'Only draft quotations can be submitted.');

        return DB::transaction(function () use ($quotation, $tenant, $actor): Quotation {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            abort_unless($quotation->status === 'draft', 422, 'Only draft quotations can be submitted.');
            $settings = $this->configuration->setting($tenant, $quotation->company, $quotation->branch, 'quotations', 'approval');
            if (! $settings) {
                $settings = $this->configuration->setting($tenant, $quotation->company, null, 'quotations', 'approval');
            }
            $requiresApproval = (bool) ($settings['requires_approval'] ?? false);
            $threshold = (float) ($settings['approval_threshold'] ?? 0);
            $requiresApproval = $requiresApproval && (float) $quotation->grand_total >= $threshold;
            $old = $quotation->status;
            $quotation->forceFill([
                'status' => $requiresApproval ? 'pending_approval' : 'approved',
                'issued_at' => now(),
                'issued_subtotal' => $quotation->subtotal,
                'issued_tax_total' => $quotation->tax_total,
                'issued_grand_total' => $quotation->grand_total,
            ])->save();
            $this->audit->record($tenant, $actor, 'quotation.submitted', 'quotations', $quotation, ['status' => $old], ['status' => $quotation->status]);

            return $quotation;
        });
    }

    public function approve(Quotation $quotation, Tenant $tenant, User $actor, ?string $reason = null): Quotation
    {
        abort_unless($this->permissions->allows($actor, $tenant, 'quotations.approve'), 403, 'You are not authorized to approve quotations.');

        return DB::transaction(function () use ($quotation, $tenant, $actor, $reason): Quotation {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            abort_unless($quotation->status === 'pending_approval', 422, 'Quotation is not pending approval.');
            $settings = $this->configuration->setting($tenant, $quotation->company, $quotation->branch, 'quotations', 'approval');
            if (! $settings) {
                $settings = $this->configuration->setting($tenant, $quotation->company, null, 'quotations', 'approval');
            }
            $authorized = $settings['authorized_approver_ids'] ?? [];
            if ($authorized !== [] && ! in_array($actor->id, array_map('intval', $authorized), true)) {
                abort(403, 'You are not an authorized approver for this quotation.');
            }
            if (($settings['separation_of_duties'] ?? true) && (int) $quotation->created_by === (int) $actor->id) {
                abort(422, 'A quotation cannot be approved by its creator.');
            }
            abort_unless(! QuotationApproval::query()->where('quotation_id', $quotation->id)->where('action', 'approved')->exists(), 422, 'This quotation has already been approved.');
            $old = $quotation->status;
            $quotation->forceFill(['status' => 'approved', 'approved_by' => $actor->id, 'issued_at' => $quotation->issued_at ?? now()])->save();
            QuotationApproval::query()->create(['tenant_id' => $tenant->id, 'company_id' => $quotation->company_id, 'quotation_id' => $quotation->id, 'actor_id' => $actor->id, 'action' => 'approved', 'reason' => $reason]);
            $this->audit->record($tenant, $actor, 'quotation.approved', 'quotations', $quotation, ['status' => $old], ['status' => 'approved', 'approved_by' => $actor->id]);

            return $quotation;
        });
    }

    public function reject(Quotation $quotation, Tenant $tenant, User $actor, ?string $reason = null): Quotation
    {
        abort_unless(trim((string) $reason) !== '', 422, 'A rejection reason is required.');
        $permission = $quotation->status === 'pending_approval' ? 'quotations.approve' : 'quotations.reject';
        abort_unless($this->permissions->allows($actor, $tenant, $permission), 403, 'You are not authorized to reject this quotation.');

        return DB::transaction(function () use ($quotation, $tenant, $actor, $reason): Quotation {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($quotation->status, ['pending_approval', 'sent'], true), 422, 'Quotation cannot be rejected in its current status.');
            if ($quotation->status === 'pending_approval') {
                $settings = $this->configuration->setting($tenant, $quotation->company, $quotation->branch, 'quotations', 'approval');
                if (! $settings) {
                    $settings = $this->configuration->setting($tenant, $quotation->company, null, 'quotations', 'approval');
                }
                $authorized = $settings['authorized_approver_ids'] ?? [];
                if ($authorized !== [] && ! in_array($actor->id, array_map('intval', $authorized), true)) {
                    abort(403, 'You are not an authorized approver for this quotation.');
                }
            }
            abort_unless(! QuotationApproval::query()->where('quotation_id', $quotation->id)->where('action', 'rejected')->exists(), 422, 'This quotation has already been rejected.');
            $old = $quotation->status;
            $quotation->forceFill(['status' => 'rejected', 'rejected_at' => now()])->save();
            QuotationApproval::query()->create(['tenant_id' => $tenant->id, 'company_id' => $quotation->company_id, 'quotation_id' => $quotation->id, 'actor_id' => $actor->id, 'action' => 'rejected', 'reason' => $reason]);
            $this->audit->record($tenant, $actor, 'quotation.rejected', 'quotations', $quotation, ['status' => $old], ['status' => 'rejected', 'reason' => $reason]);

            return $quotation;
        });
    }

    public function transition(Quotation $quotation, Tenant $tenant, User $actor, string $action): Quotation
    {
        $permission = match ($action) {
            'send' => 'quotations.send',
            'accept' => 'quotations.accept',
            'cancel', 'expire' => 'quotations.cancel',
            default => null,
        };
        abort_unless($permission && $this->permissions->allows($actor, $tenant, $permission), 403, 'You are not authorized for this quotation action.');

        return DB::transaction(function () use ($quotation, $tenant, $actor, $action): Quotation {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            $allowed = match ($action) {
                'send' => $quotation->status === 'approved',
                'accept' => $quotation->status === 'sent' && ($quotation->valid_until->isFuture() || $quotation->valid_until->isToday()),
                'cancel' => ! in_array($quotation->status, ['accepted', 'cancelled'], true),
                'expire' => in_array($quotation->status, ['draft', 'pending_approval', 'approved', 'sent'], true),
                default => false,
            };
            abort_unless($allowed, 422, 'This status transition is not allowed.');
            $old = $quotation->status;
            $new = match ($action) {
                'send' => 'sent', 'accept' => 'accepted', 'cancel' => 'cancelled', 'expire' => 'expired'
            };
            $attributes = ['status' => $new];
            if ($action === 'send') {
                $attributes['sent_at'] = now();
            }
            if ($action === 'accept') {
                $attributes['accepted_at'] = now();
            }
            if ($action === 'cancel') {
                $attributes['cancelled_at'] = now();
            }
            if ($action === 'expire') {
                $attributes['expires_at'] = now();
            }
            $quotation->forceFill($attributes)->save();
            $this->audit->record($tenant, $actor, 'quotation.status_changed', 'quotations', $quotation, ['status' => $old], ['status' => $new]);

            return $quotation;
        });
    }

    public function revise(Quotation $quotation, Tenant $tenant, Company $company, ?Branch $branch, User $actor): Quotation
    {
        abort_unless(in_array($quotation->status, ['sent', 'accepted', 'rejected', 'expired'], true), 422, 'Only issued or closed quotations can be revised.');

        return DB::transaction(function () use ($quotation, $tenant, $company, $branch, $actor): Quotation {
            $copy = $quotation->replicate(['id', 'quotation_number', 'issued_at', 'sent_at', 'accepted_at', 'rejected_at', 'cancelled_at', 'expires_at', 'approved_by', 'created_at', 'updated_at', 'deleted_at']);
            $copy->forceFill([
                'tenant_id' => $tenant->id,
                'company_id' => $company->id,
                'branch_id' => $branch?->id,
                'customer_id' => $quotation->customer_id,
                'original_quotation_id' => $quotation->original_quotation_id ?? $quotation->id,
                'quotation_number' => $this->configuration->allocateDocumentNumber($this->defaultSequence($tenant, $company, $branch)),
                'status' => 'draft',
                'revision_number' => $quotation->revision_number + 1,
                'created_by' => $actor->id,
            ]);
            $copy->save();
            foreach ($quotation->items as $item) {
                $newItem = $item->replicate(['id', 'quotation_id', 'created_at', 'updated_at']);
                $newItem->forceFill(['quotation_id' => $copy->id, 'tenant_id' => $tenant->id, 'company_id' => $company->id])->save();
            }
            $this->recordRevision($tenant, $company, $copy, $actor);
            $this->audit->record($tenant, $actor, 'quotation.revision_created', 'quotations', $copy, ['source_quotation_id' => $quotation->id], ['quotation_id' => $copy->id, 'revision_number' => $copy->revision_number]);

            return $copy;
        });
    }

    public function prepareSalesOrderConversion(Quotation $quotation, Tenant $tenant, User $actor): QuotationConversionHistory
    {
        abort_unless($quotation->status === 'accepted', 422, 'Only accepted quotations can be converted.');
        $existing = $quotation->conversionHistories()->where('target_module', 'sales_order')->where('status', 'prepared')->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($quotation, $tenant, $actor): QuotationConversionHistory {
            $history = QuotationConversionHistory::query()->create([
                'tenant_id' => $tenant->id,
                'company_id' => $quotation->company_id,
                'quotation_id' => $quotation->id,
                'target_module' => 'sales_order',
                'converted_by' => $actor->id,
                'status' => 'prepared',
                'snapshot' => [
                    'quotation_number' => $quotation->quotation_number,
                    'customer_id' => $quotation->customer_id,
                    'customer_snapshot' => $quotation->customer_snapshot,
                    'subtotal' => $quotation->issued_subtotal ?? $quotation->subtotal,
                    'tax_total' => $quotation->issued_tax_total ?? $quotation->tax_total,
                    'grand_total' => $quotation->issued_grand_total ?? $quotation->grand_total,
                    'items' => $quotation->items->map(fn ($item) => $item->only(['item_code', 'description', 'unit', 'quantity', 'unit_price', 'discount_type', 'discount_value', 'discount_amount', 'tax_code_id', 'tax_rate_snapshot', 'tax_method_snapshot', 'tax_amount', 'line_subtotal', 'line_total', 'display_order']))->all(),
                ],
            ]);
            $this->audit->record($tenant, $actor, 'quotation.sales_order_conversion_prepared', 'quotations', $quotation, null, ['quotation_id' => $quotation->id, 'target_module' => 'sales_order']);

            return $history;
        });
    }

    public function calculate(Tenant $tenant, Company $company, array $items, string $documentDiscountType, string $documentDiscountValue): array
    {
        $precision = (int) (FinancialSetting::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->value('decimal_precision') ?? 2);
        $precision = max(0, min(6, $precision));
        $scale = 4;
        $calculatedItems = [];
        $subtotalScale4 = 0;
        $taxScale4 = 0;

        foreach (array_values($items) as $index => $item) {
            $quantity = $this->decimalInt((string) ($item['quantity'] ?? '1'), $scale);
            $unitPrice = $this->decimalInt((string) ($item['unit_price'] ?? '0'), $scale);
            $gross = $this->multiplyScaled($quantity, $unitPrice, $scale);
            $discountType = $item['discount_type'] ?? 'fixed';
            $discountValue = $this->decimalInt((string) ($item['discount_value'] ?? '0'), $scale);
            $discount = $discountType === 'percent'
                ? $this->percentScaled($gross, $discountValue, $scale)
                : $discountValue;
            $net = max(0, $gross - $discount);
            $taxCode = isset($item['tax_code_id']) && $item['tax_code_id'] !== ''
                ? TaxCode::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->whereKey((int) $item['tax_code_id'])->where('is_active', true)->where('effective_from', '<=', now()->toDateString())->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))->first()
                : null;
            $taxRate = $taxCode ? $this->decimalInt((string) $taxCode->rate, $scale) : 0;
            $taxMethod = $taxCode ? $taxCode->calculation_method : 'exempt';
            $lineTax = $taxMethod === 'inclusive'
                ? $net - intdiv($net * (100 * (10 ** $scale)), (100 * (10 ** $scale)) + $taxRate)
                : ($taxMethod === 'exclusive' ? $this->percentScaled($net, $taxRate, $scale) : 0);
            $lineTotal = $taxMethod === 'inclusive' ? $net : $net + $lineTax;
            $subtotalScale4 += $net;
            $taxScale4 += $lineTax;
            $calculatedItems[] = [
                ...$item,
                'tax_code_id' => $taxCode?->id,
                'tax_rate_snapshot' => $this->scaledString($taxRate, $scale),
                'tax_method_snapshot' => $taxMethod,
                'discount_amount' => $this->scaledString($discount, $scale),
                'tax_amount' => $this->scaledString($lineTax, $scale),
                'line_subtotal' => $this->scaledString($net, $scale),
                'line_total' => $this->scaledString($lineTotal, $scale),
                'display_order' => $index,
            ];
        }

        $documentDiscount = $documentDiscountType === 'percent'
            ? $this->percentScaled($subtotalScale4, $this->decimalInt($documentDiscountValue, $scale), $scale)
            : $this->decimalInt($documentDiscountValue, $scale);
        $netSubtotal = max(0, $subtotalScale4 - $documentDiscount);
        $grandTotal = $netSubtotal + $taxScale4;

        return [
            'items' => $calculatedItems,
            'document_discount' => $this->scaledString($documentDiscount, $scale),
            'subtotal' => $this->scaledString($this->roundFromScale($netSubtotal, $scale, $precision), $precision),
            'tax_total' => $this->scaledString($this->roundFromScale($taxScale4, $scale, $precision), $precision),
            'grand_total' => $this->scaledString($this->roundFromScale($grandTotal, $scale, $precision), $precision),
        ];
    }

    private function replaceItems(Tenant $tenant, Company $company, Quotation $quotation, array $items): void
    {
        $quotation->items()->delete();
        foreach ($items as $item) {
            QuotationItem::query()->create([
                'tenant_id' => $tenant->id,
                'company_id' => $company->id,
                'quotation_id' => $quotation->id,
                'product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null,
                'item_code' => $item['item_code'] ?? null,
                'description' => $item['description'],
                'unit' => $item['unit'] ?? 'unit',
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'discount_type' => $item['discount_type'] ?? 'fixed',
                'discount_value' => $item['discount_value'] ?? '0',
                'discount_amount' => $item['discount_amount'],
                'tax_code_id' => $item['tax_code_id'],
                'tax_rate_snapshot' => $item['tax_rate_snapshot'],
                'tax_method_snapshot' => $item['tax_method_snapshot'],
                'tax_amount' => $item['tax_amount'],
                'line_subtotal' => $item['line_subtotal'],
                'line_total' => $item['line_total'],
                'display_order' => $item['display_order'],
            ]);
        }
    }

    private function recordRevision(Tenant $tenant, Company $company, Quotation $quotation, User $actor): void
    {
        QuotationRevision::query()->updateOrCreate(
            ['quotation_id' => $quotation->id, 'revision_number' => $quotation->revision_number],
            [
                'tenant_id' => $tenant->id,
                'company_id' => $company->id,
                'created_by' => $actor->id,
                'snapshot' => [
                    'quotation' => $quotation->only(['quotation_number', 'reference_number', 'subject', 'description', 'payment_terms', 'delivery_terms', 'internal_notes', 'customer_notes', 'quotation_date', 'valid_until', 'currency', 'exchange_rate', 'subtotal', 'tax_total', 'grand_total', 'status', 'revision_number']),
                    'items' => $quotation->items()->get()->map(fn ($item) => $item->only(['item_code', 'description', 'unit', 'quantity', 'unit_price', 'discount_type', 'discount_value', 'discount_amount', 'tax_code_id', 'tax_rate_snapshot', 'tax_method_snapshot', 'tax_amount', 'line_subtotal', 'line_total', 'display_order']))->all(),
                ],
            ],
        );
    }

    private function defaultSequence(Tenant $tenant, Company $company, ?Branch $branch): DocumentNumberSequence
    {
        $sequence = DocumentNumberSequence::query()
            ->where('tenant_id', $tenant->id)->where('company_id', $company->id)
            ->where(function ($q) use ($branch) {
                $q->whereNull('branch_id');
                if ($branch) {
                    $q->orWhere('branch_id', $branch->id);
                }
            })
            ->where('document_type', 'quotation')->orderByRaw('branch_id IS NULL')->first();
        abort_unless($sequence, 422, 'Quotation numbering is not configured.');

        return $sequence;
    }

    private function decimalInt(string $value, int $scale): int
    {
        $value = trim($value);
        if (! preg_match('/^(?:\d+)(?:\.\d+)?$/', $value)) {
            throw ValidationException::withMessages(['items' => 'Invalid decimal monetary value: '.$value]);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, $scale), $scale, '0');

        return ((int) $whole * (10 ** $scale)) + (int) ($fraction ?: 0);
    }

    private function multiplyScaled(int $left, int $right, int $scale): int
    {
        $denominator = 10 ** $scale;

        return intdiv($left * $right + intdiv($denominator, 2), $denominator);
    }

    private function percentScaled(int $base, int $percent, int $scale): int
    {
        $denominator = 100 * (10 ** $scale);

        return intdiv($base * $percent + intdiv($denominator, 2), $denominator);
    }

    private function divideScaled(int $numerator, int $denominator, int $scale): int
    {
        return $denominator === 0 ? 0 : (int) round(($numerator / $denominator) * (10 ** $scale));
    }

    private function roundFromScale(int $value, int $fromScale, int $toScale): int
    {
        if ($toScale >= $fromScale) {
            return $value * (10 ** ($toScale - $fromScale));
        }
        $divisor = 10 ** ($fromScale - $toScale);
        $valueInTargetScale = intdiv($value + intdiv($divisor, 2), $divisor);

        return $valueInTargetScale;
    }

    private function scaledString(int $value, int $scale): string
    {
        $factor = 10 ** $scale;
        $whole = intdiv($value, $factor);
        $fraction = str_pad((string) abs($value % $factor), $scale, '0', STR_PAD_LEFT);

        return rtrim($whole.'.'.$fraction, '0') === $whole.'.' ? (string) $whole : rtrim($whole.'.'.$fraction, '0');
    }
}
