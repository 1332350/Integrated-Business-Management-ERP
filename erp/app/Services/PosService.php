<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PosHeldSale;
use App\Models\PosHeldSaleItem;
use App\Models\PosSale;
use App\Models\PosSession;
use App\Models\PosSessionMovement;
use App\Models\PosTerminal;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosService
{
    public function __construct(
        private readonly QuotationService $calculations,
        private readonly InvoiceService $invoices,
        private readonly PermissionService $permissions,
        private readonly AuditService $audit,
    ) {}

    public function openSession(Tenant $tenant, Company $company, Branch $branch, PosTerminal $terminal, User $cashier, string $openingFloat): PosSession
    {
        abort_unless($this->permissions->allows($cashier, $tenant, 'pos.open_session'), 403, 'Not authorized to open POS sessions.');
        abort_unless((int) $terminal->branch_id == (int) $branch->id, 403, 'Terminal does not belong to active branch.');
        abort_unless($terminal->is_active, 422, 'Terminal is inactive.');
        $ids = (array) $terminal->authorized_cashier_ids;
        if ($ids !== [] && ! in_array($cashier->id, array_map('intval', $ids), true)) {
            abort(403, 'Cashier is not authorized for this terminal.');
        }

        return DB::transaction(function () use ($tenant, $company, $branch, $terminal, $cashier, $openingFloat): PosSession {
            $terminal = PosTerminal::query()->whereKey($terminal->id)->lockForUpdate()->firstOrFail();
            if (PosSession::query()->where('tenant_id', $tenant->id)->where('terminal_id', $terminal->id)->where('status', 'open')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['terminal' => 'A POS session is already open for this terminal.']);
            }
            $float = $this->decimalValue($openingFloat);
            $session = PosSession::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'terminal_id' => $terminal->id, 'cashier_id' => $cashier->id,
                'opening_float' => $this->formatDecimal($float), 'expected_cash' => $this->formatDecimal($float), 'status' => 'open', 'opened_at' => now(),
            ]);
            $this->audit->record($tenant, $cashier, 'pos.session.opened', 'pos', $session, null, ['terminal_id' => $terminal->id, 'opening_float' => $session->opening_float]);

            return $session;
        });
    }

    public function moveCash(Tenant $tenant, PosSession $session, User $actor, string $type, string $amount, string $reason): PosSessionMovement
    {
        abort_unless(in_array($type, ['in', 'out'], true), 422, 'Invalid cash movement.');
        abort_unless($session->status === 'open', 422, 'Cash movements require an open session.');
        abort_unless($this->permissions->allows($actor, $tenant, $type === 'in' ? 'pos.cash_in' : 'pos.cash_out'), 403, 'Not authorized for cash movement.');

        return DB::transaction(function () use ($tenant, $session, $actor, $type, $amount, $reason): PosSessionMovement {
            $session = PosSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($session->status === 'open', 422, 'Cash movements require an open session.');
            $value = $this->decimalValue($amount);
            abort_unless($value > 0, 422, 'Cash movement amount must be positive.');
            $movement = PosSessionMovement::query()->create(['tenant_id' => $tenant->id, 'company_id' => $session->company_id, 'session_id' => $session->id, 'movement_type' => $type, 'amount' => $this->formatDecimal($value), 'reason' => $reason, 'actor_id' => $actor->id]);
            $expected = $this->decimalValue((string) $session->expected_cash);
            $session->forceFill(['expected_cash' => $this->formatDecimal($type === 'in' ? $expected + $value : max(0, $expected - $value))])->save();
            $this->audit->record($tenant, $actor, 'pos.cash_movement', 'pos', $session, null, ['movement_type' => $type, 'amount' => $movement->amount, 'reason' => $reason]);

            return $movement;
        });
    }

    public function closeSession(Tenant $tenant, PosSession $session, User $actor, string $actualCash): PosSession
    {
        abort_unless($session->status === 'open', 422, 'Session is already closed.');
        if ((int) $session->cashier_id != (int) $actor->id) {
            abort_unless($this->permissions->allows($actor, $tenant, 'pos.close_session'), 403, 'Not authorized to close another cashier session.');
        } else {
            abort_unless($this->permissions->allows($actor, $tenant, 'pos.close_session'), 403, 'Not authorized to close POS sessions.');
        }

        return DB::transaction(function () use ($tenant, $session, $actor, $actualCash): PosSession {
            $session = PosSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($session->status === 'open', 422, 'Session is already closed.');
            $actual = $this->decimalValue($actualCash);
            $expected = $this->decimalValue((string) $session->expected_cash);
            $difference = $actual - $expected;
            $session->forceFill(['actual_cash' => $this->formatDecimal($actual), 'cash_difference' => $this->formatDecimal($difference), 'status' => 'closed', 'closed_at' => now(), 'closed_by' => $actor->id])->save();
            $this->audit->record($tenant, $actor, 'pos.session.closed', 'pos', $session, ['status' => 'open'], ['status' => 'closed', 'expected_cash' => $session->expected_cash, 'actual_cash' => $session->actual_cash, 'cash_difference' => $session->cash_difference]);

            return $session;
        });
    }

    public function holdSale(Tenant $tenant, Company $company, Branch $branch, PosTerminal $terminal, ?PosSession $session, ?Customer $customer, User $cashier, array $items): PosHeldSale
    {
        abort_unless($this->permissions->allows($cashier, $tenant, 'pos.hold_sale'), 403, 'Not authorized to hold POS sales.');

        return DB::transaction(function () use ($tenant, $company, $branch, $terminal, $session, $cashier, $customer, $items): PosHeldSale {
            $held = PosHeldSale::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'terminal_id' => $terminal->id, 'session_id' => $session?->id,
                'cashier_id' => $cashier->id, 'customer_id' => $customer?->id, 'held_number' => 'HELD-'.$terminal->terminal_code.'-'.now()->format('YmdHis').'-'.str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT),
                'cart_snapshot' => ['items' => $items], 'status' => 'held', 'held_at' => now(),
            ]);
            foreach ($items as $item) {
                PosHeldSaleItem::query()->create([
                    'tenant_id' => $tenant->id, 'company_id' => $company->id, 'held_sale_id' => $held->id, 'item_code' => $item['item_code'] ?? null, 'barcode' => $item['barcode'] ?? null,
                    'description' => $item['description'], 'unit' => $item['unit'] ?? 'unit', 'quantity' => $item['quantity'], 'unit_price' => $item['unit_price'], 'discount_type' => $item['discount_type'] ?? 'fixed', 'discount_value' => $item['discount_value'] ?? '0', 'tax_code_id' => $item['tax_code_id'] ?? null,
                ]);
            }
            $this->audit->record($tenant, $cashier, 'pos.sale.held', 'pos', $held, null, ['held_number' => $held->held_number]);

            return $held;
        });
    }

    public function resumeSale(Tenant $tenant, PosHeldSale $held, User $cashier): PosHeldSale
    {
        abort_unless($this->permissions->allows($cashier, $tenant, 'pos.resume_sale'), 403, 'Not authorized to resume held sales.');

        return DB::transaction(function () use ($held, $tenant, $cashier): PosHeldSale {
            $held = PosHeldSale::query()->whereKey($held->id)->lockForUpdate()->firstOrFail();
            abort_unless($held->status === 'held', 422, 'Held sale is already resumed or cancelled.');
            abort_unless((int) $held->cashier_id == (int) $cashier->id || $this->permissions->allows($cashier, $tenant, 'pos.manage_terminals'), 403, 'Held sale belongs to another cashier.');
            $held->forceFill(['status' => 'resumed', 'resumed_at' => now()])->save();
            $this->audit->record($tenant, $cashier, 'pos.sale.resumed', 'pos', $held, ['status' => 'held'], ['status' => 'resumed']);

            return $held;
        });
    }

    public function checkout(Tenant $tenant, Company $company, Branch $branch, PosTerminal $terminal, PosSession $session, ?Customer $customer, User $cashier, array $data): PosSale
    {
        abort_unless($this->permissions->allows($cashier, $tenant, 'pos.create_sale'), 403, 'Not authorized to create POS sales.');

        return DB::transaction(function () use ($tenant, $company, $branch, $terminal, $session, $customer, $cashier, $data): PosSale {
            $session = PosSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($session->status === 'open', 422, 'Checkout requires an open POS session.');
            $checkoutKey = trim((string) ($data['checkout_key'] ?? ''));
            if ($checkoutKey !== '') {
                $existing = PosSale::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('checkout_key', $checkoutKey)->first();
                if ($existing) {
                    return $existing;
                }
            }
            abort_unless((int) $session->cashier_id == (int) $cashier->id, 403, 'Session belongs to another cashier.');
            $calculated = $this->calculations->calculate($tenant, $company, $data['items'] ?? [], $data['document_discount_type'] ?? 'fixed', $data['discount_amount'] ?? '0');
            $paymentBreakdown = $data['payments'] ?? [];
            $amount = $this->decimalValue((string) $calculated['grand_total']);
            $paid = 0;
            foreach ($paymentBreakdown as $payment) {
                $paid += $this->decimalValue((string) ($payment['amount'] ?? '0'));
                if (! in_array($payment['method'] ?? '', ['cash', 'card', 'bank_transfer', 'other'], true)) {
                    throw ValidationException::withMessages(['payments' => 'Invalid payment method.']);
                }
            }
            abort_unless($paid >= $amount, 422, 'Payments do not cover the transaction total.');
            $paymentData = [
                'customer_id' => $customer?->id,
                'branch_id' => $branch->id,
                'payment_date' => now()->toDateString(),
                'method' => 'cash',
                'amount' => $this->formatDecimal($amount), 'currency' => $data['currency'] ?? $company->currency_code ?? 'USD',
                'allocations' => [],
            ];
            $invoiceData = [
                'customer_id' => $customer?->id, 'branch_id' => $branch->id, 'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(),
                'currency' => $data['currency'] ?? $company->currency_code ?? 'USD', 'exchange_rate' => '1', 'document_discount_type' => $data['document_discount_type'] ?? 'fixed', 'discount_amount' => $data['discount_amount'] ?? '0', 'items' => $data['items'] ?? [],
            ];
            if (! $customer) {
                $customer = Customer::query()->firstOrCreate(
                    ['tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_code' => 'WALK-IN'],
                    ['branch_id' => $branch->id, 'customer_type' => 'individual', 'name' => 'Walk-in Customer', 'status' => 'active', 'credit_limit' => 0],
                );
            }
            $paymentData['customer_id'] = $customer->id;
            $invoiceData['customer_id'] = $customer->id;
            $invoice = $this->invoices->createDirect($tenant, $company, $branch, $customer, $cashier, $invoiceData);
            $this->invoices->issue($invoice, $tenant, $cashier);
            $paymentData['allocations'] = [['invoice_id' => $invoice->id, 'amount' => $this->formatDecimal($amount)]];
            $payment = $this->invoices->recordPayment($tenant, $company, $branch, $customer, $cashier, $paymentData);
            $cashTendered = 0;
            foreach ($paymentBreakdown as $paymentLine) {
                if (($paymentLine['method'] ?? '') === 'cash') {
                    $cashTendered += $this->decimalValue((string) ($paymentLine['amount'] ?? '0'));
                }
            }
            $change = max(0, $cashTendered - $amount);
            $posNumber = 'POS-'.$terminal->terminal_code.'-'.now()->format('YmdHis').'-'.str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT);
            $pos = PosSale::query()->create([
                'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'terminal_id' => $terminal->id, 'session_id' => $session->id, 'cashier_id' => $cashier->id,
                'customer_id' => $customer?->id, 'invoice_id' => $invoice->id, 'payment_id' => $payment->id, 'pos_number' => $posNumber, 'checkout_key' => trim((string) ($data['checkout_key'] ?? '')) ?: null, 'subtotal' => $calculated['subtotal'],
                'discount_total' => $calculated['document_discount'], 'tax_total' => $calculated['tax_total'], 'grand_total' => $calculated['grand_total'], 'cash_tendered' => $this->formatDecimal($cashTendered),
                'change_amount' => $this->formatDecimal($change), 'payment_breakdown' => $paymentBreakdown, 'status' => 'completed',
            ]);
            $cashNet = max(0, $cashTendered - $change);
            $session->forceFill(['expected_cash' => $this->formatDecimal($this->decimalValue((string) $session->expected_cash) + $cashNet)])->save();
            $this->audit->record($tenant, $cashier, 'pos.sale.created', 'pos', $pos, null, ['pos_number' => $posNumber, 'invoice_id' => $invoice->id, 'payment_id' => $payment->id]);

            return $pos;
        });
    }

    private function decimalValue(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            $value = '0';
        }
        if (! preg_match('/^(?:\d+)(?:\.\d+)?$/', $value)) {
            throw ValidationException::withMessages(['amount' => 'Invalid decimal monetary value.']);
        }
        [$whole,$fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, 4), 4, '0');

        return ((int) $whole * 10000) + (int) $fraction;
    }

    private function formatDecimal(int $value): string
    {
        $whole = intdiv($value, 10000);
        $fraction = str_pad((string) abs($value % 10000), 4, '0', STR_PAD_LEFT);

        return $whole.'.'.$fraction;
    }
}
