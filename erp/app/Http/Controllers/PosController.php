<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PosHeldSale;
use App\Models\PosSale;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\TaxCode;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\InvoiceService;
use App\Services\LocationAccessService;
use App\Services\PermissionService;
use App\Services\PosService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(private readonly PosService $pos, private readonly InvoiceService $invoices, private readonly LocationAccessService $locations, private readonly PermissionService $permissions) {}

    public function dashboard(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $sales = $this->visibleSales($request, $tenant, $company);
        $sessions = $this->visibleSessions($request, $tenant, $company);
        $held = $this->visibleHeld($request, $tenant, $company);
        $data = ['tenant' => $tenant, 'company' => $company, 'todaySales' => (clone $sales)->whereDate('created_at', now()->toDateString())->sum('grand_total'), 'completedSales' => (clone $sales)->where('status', 'completed')->count(), 'openSessions' => (clone $sessions)->where('status', 'open')->count(), 'heldSales' => (clone $held)->where('status', 'held')->count(), 'recent' => (clone $sales)->latest()->limit(8)->get()];

        return view('pos.dashboard', $data);
    }

    public function terminals(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $terminals = PosTerminal::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->when($active = (int) $request->session()->get('active_branch_id'), fn ($q) => $q->where('branch_id', $active))->get();
        $branches = $this->authorizedBranches($request, $tenant, $company);
        $warehouses = Warehouse::query()->whereHas('branch.company', fn ($q) => $q->where('tenant_id', $tenant->id))->orderBy('warehouse_name')->get();

        return view('pos.terminals', compact('tenant', 'company', 'terminals', 'branches', 'warehouses'));
    }

    public function storeTerminal(Request $request)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['branch_id' => ['required', 'integer'], 'warehouse_id' => ['nullable', 'integer'], 'terminal_code' => ['required', 'string', 'max:24'], 'terminal_name' => ['required', 'string', 'max:160'], 'payment_methods' => ['required', 'array', 'min:1'], 'payment_methods.*' => ['in:cash,card,bank_transfer,other'], 'is_active' => ['sometimes', 'boolean'], 'authorized_cashier_ids' => ['nullable', 'array'], 'authorized_cashier_ids.*' => ['integer']]);
        $branch = Branch::query()->where('company_id', $company->id)->findOrFail($data['branch_id']);
        abort_unless($this->locations->canAccessBranch($request->user(), $tenant, $branch, true), 403);
        if (! empty($data['warehouse_id'])) {
            abort_unless(Warehouse::query()->whereKey($data['warehouse_id'])->where('branch_id', $branch->id)->exists(), 422, 'Warehouse must belong to terminal branch.');
        }
        $terminal = PosTerminal::query()->create([
            'tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'warehouse_id' => $data['warehouse_id'] ?? null,
            'terminal_code' => strtoupper(trim($data['terminal_code'])), 'terminal_name' => $data['terminal_name'], 'receipt_settings' => ['print' => 'thermal-80'],
            'payment_methods' => array_values($data['payment_methods']), 'authorized_cashier_ids' => array_values(array_map('intval', $data['authorized_cashier_ids'] ?? [])), 'is_active' => $request->boolean('is_active', true),
        ]);
        app(AuditService::class)->record($tenant, $request->user(), 'pos.terminal.created', 'pos', $terminal, null, ['terminal_code' => $terminal->terminal_code, 'branch_id' => $branch->id]);

        return back()->with('status', 'POS terminal created.');
    }

    public function open(Request $request)
    {
        [$tenant,$company] = $this->scope($request);
        $terminals = $this->authorizedTerminals($request, $tenant, $company)->where('is_active', true)->get();

        return view('pos.open', compact('tenant', 'company', 'terminals'));
    }

    public function openSession(Request $request)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['terminal_id' => ['required', 'integer'], 'opening_float' => ['required', 'numeric', 'decimal:0,4', 'min:0']]);
        $terminal = $this->authorizedTerminals($request, $tenant, $company)->findOrFail($data['terminal_id']);
        $branch = Branch::query()->where('company_id', $company->id)->findOrFail($terminal->branch_id);
        $session = $this->pos->openSession($tenant, $company, $branch, $terminal, $request->user(), $data['opening_float']);

        return redirect()->route('pos.session.show', $session)->with('status', 'POS session opened.');
    }

    public function session(Request $request, PosSession $session): View
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $session->tenant_id == (int) $tenant->id && (int) $session->company_id == (int) $company->id, 404);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            abort_unless((int) $session->branch_id == $active, 404);
        }
        $session->load(['terminal', 'movements']);

        return view('pos.session', compact('tenant', 'company', 'session'));
    }

    public function close(Request $request, PosSession $session)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['actual_cash' => ['required', 'numeric', 'decimal:0,4', 'min:0']]);
        abort_unless((int) $session->tenant_id == (int) $tenant->id && (int) $session->company_id == (int) $company->id, 404);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            abort_unless((int) $session->branch_id == $active, 404);
        }
        $this->pos->closeSession($tenant, $session, $request->user(), $data['actual_cash']);

        return back()->with('status', 'POS session closed.');
    }

    public function movement(Request $request, PosSession $session)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['movement_type' => ['required', 'in:in,out'], 'amount' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001'], 'reason' => ['required', 'string', 'max:1000']]);
        abort_unless((int) $session->tenant_id == (int) $tenant->id && (int) $session->company_id == (int) $company->id, 404);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            abort_unless((int) $session->branch_id == $active, 404);
        }
        $this->pos->moveCash($tenant, $session, $request->user(), $data['movement_type'], $data['amount'], $data['reason']);

        return back()->with('status', 'Cash movement recorded.');
    }

    public function speed(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $taxes = TaxCode::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->get();
        $terminals = $this->authorizedTerminals($request, $tenant, $company)->where('is_active', true)->get();
        $sessions = PosSession::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('cashier_id', $request->user()->id)->where('status', 'open')->get();
        $customers = $this->visibleCustomers($request, $tenant, $company)->where('status', 'active')->orderBy('name')->get();

        return view('pos.speed', compact('tenant', 'company', 'taxes', 'terminals', 'sessions', 'customers'));
    }

    public function standard(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $taxes = TaxCode::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->get();
        $terminals = $this->authorizedTerminals($request, $tenant, $company)->where('is_active', true)->get();
        $sessions = PosSession::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('cashier_id', $request->user()->id)->where('status', 'open')->get();
        $customers = $this->visibleCustomers($request, $tenant, $company)->where('status', 'active')->orderBy('name')->get();

        return view('pos.standard', compact('tenant', 'company', 'taxes', 'terminals', 'sessions', 'customers'));
    }

    public function checkout(Request $request)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate([
            'terminal_id' => ['required', 'integer'], 'session_id' => ['required', 'integer'], 'customer_id' => ['nullable', 'integer'], 'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'checkout_key' => ['nullable', 'string', 'max:100'],
            'document_discount_type' => ['required', 'in:fixed,percent'], 'discount_amount' => ['required', 'numeric', 'decimal:0,4', 'min:0'], 'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'], 'items.*.item_code' => ['nullable', 'string', 'max:100'], 'items.*.barcode' => ['nullable', 'string', 'max:100'], 'items.*.unit' => ['required', 'string', 'max:32'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001'], 'items.*.unit_price' => ['required', 'numeric', 'decimal:0,4', 'min:0'], 'items.*.discount_type' => ['required', 'in:fixed,percent'], 'items.*.discount_value' => ['required', 'numeric', 'decimal:0,4', 'min:0'], 'items.*.tax_code_id' => ['nullable', 'integer'],
            'payments' => ['required', 'array', 'min:1'], 'payments.*.method' => ['required', 'in:cash,card,bank_transfer,other'], 'payments.*.amount' => ['required', 'numeric', 'decimal:0,4', 'min:0'], 'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ]);
        $terminal = $this->authorizedTerminals($request, $tenant, $company)->findOrFail($data['terminal_id']);
        $session = PosSession::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('terminal_id', $terminal->id)->where('cashier_id', $request->user()->id)->findOrFail($data['session_id']);
        $branch = Branch::query()->where('company_id', $company->id)->findOrFail($terminal->branch_id);
        $customer = ! empty($data['customer_id']) ? $this->visibleCustomers($request, $tenant, $company)->findOrFail($data['customer_id']) : null;
        $sale = $this->pos->checkout($tenant, $company, $branch, $terminal, $session, $customer, $request->user(), $data);

        return redirect()->route('pos.receipt', $sale)->with('status', 'POS sale completed.');
    }

    public function hold(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $held = $this->visibleHeld($request, $tenant, $company)->latest()->paginate(20);

        return view('pos.held', compact('tenant', 'company', 'held'));
    }

    public function holdSale(Request $request)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['terminal_id' => ['required', 'integer'], 'session_id' => ['nullable', 'integer'], 'customer_id' => ['nullable', 'integer'], 'items' => ['required', 'array', 'min:1'], 'items.*.description' => ['required', 'string', 'max:255'], 'items.*.item_code' => ['nullable', 'string', 'max:100'], 'items.*.barcode' => ['nullable', 'string', 'max:100'], 'items.*.unit' => ['required', 'string', 'max:32'], 'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001'], 'items.*.unit_price' => ['required', 'numeric', 'decimal:0,4', 'min:0'], 'items.*.discount_type' => ['nullable', 'in:fixed,percent'], 'items.*.discount_value' => ['nullable', 'numeric', 'decimal:0,4', 'min:0'], 'items.*.tax_code_id' => ['nullable', 'integer']]);
        $terminal = $this->authorizedTerminals($request, $tenant, $company)->findOrFail($data['terminal_id']);
        $branch = Branch::query()->where('company_id', $company->id)->findOrFail($terminal->branch_id);
        $session = ! empty($data['session_id']) ? PosSession::query()->where('tenant_id', $tenant->id)->where('cashier_id', $request->user()->id)->findOrFail($data['session_id']) : null;
        $customer = ! empty($data['customer_id']) ? $this->visibleCustomers($request, $tenant, $company)->findOrFail($data['customer_id']) : null;
        $held = $this->pos->holdSale($tenant, $company, $branch, $terminal, $session, $customer, $request->user(), $data['items']);

        return back()->with('status', 'Sale held '.$held->held_number.'.');
    }

    public function resume(Request $request, PosHeldSale $held)
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $held->tenant_id == (int) $tenant->id && (int) $held->company_id == (int) $company->id, 404);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            abort_unless((int) $held->branch_id == $active, 404);
        }
        $this->pos->resumeSale($tenant, $held, $request->user());

        return back()->with('status', 'Held sale resumed.');
    }

    public function receipt(Request $request, PosSale $sale): View
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $sale->tenant_id == (int) $tenant->id && (int) $sale->company_id == (int) $company->id, 404);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            abort_unless((int) $sale->branch_id == $active, 404);
        }
        $sale->load(['terminal', 'session', 'customer']);
        app(AuditService::class)->record($tenant, $request->user(), 'pos.receipt.generated', 'pos', $sale, null, ['pos_number' => $sale->pos_number]);

        return view('pos.receipt', compact('tenant', 'company', 'sale'));
    }

    public function cancelSale(Request $request, PosSale $sale)
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $sale->tenant_id == (int) $tenant->id && (int) $sale->company_id == (int) $company->id, 404);
        abort_unless($this->permissions->allows($request->user(), $tenant, 'pos.cancel_sale'), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($sale, $tenant, $request, $data): void {
            $sale = PosSale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            abort_unless($sale->status === 'completed', 422, 'POS sale is not cancellable.');
            if ($sale->invoice_id) {
                $invoice = Invoice::query()->whereKey($sale->invoice_id)->lockForUpdate()->first();
                if ($invoice) {
                    $this->invoices->createAdjustment($invoice, $tenant, $request->user(), 'credit_note', $data['reason'], (string) $sale->grand_total);
                }
            }
            $sale->forceFill(['status' => 'cancelled'])->save();
            app(AuditService::class)->record($tenant, $request->user(), 'pos.sale.cancelled', 'pos', $sale, ['status' => 'completed'], ['status' => 'cancelled', 'reason' => $data['reason']]);
        });

        return back()->with('status', 'POS sale cancelled and credit adjustment prepared.');
    }

    public function reports(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $sales = $this->visibleSales($request, $tenant, $company)->latest()->paginate(30);
        $sessions = $this->visibleSessions($request, $tenant, $company)->latest()->paginate(30);

        return view('pos.reports', compact('tenant', 'company', 'sales', 'sessions'));
    }

    private function scope(Request $request): array
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $company = $tenant->companies()->orderBy('company_code')->first();
        abort_unless($company !== null, 404, 'Create a company before using POS.');

        return [$tenant, $company];
    }

    private function authorizedBranches(Request $request, Tenant $tenant, $company)
    {
        $query = Branch::query()->where('company_id', $company->id)->where('is_active', true)->orderBy('branch_name');

        return $query->get()->filter(fn ($branch) => $this->locations->canAccessBranch($request->user(), $tenant, $branch));
    }

    private function authorizedTerminals(Request $request, Tenant $tenant, $company)
    {
        $query = PosTerminal::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            $query->where('branch_id', $active);
        } else {
            $user = $request->user();
            if (! $this->locations->isOwner($tenant, $user)) {
                $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
                if (! $policy?->all_branches) {
                    $ids = DB::table('user_branch_access')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->pluck('branch_id');
                    $query->whereIn('branch_id', $ids);
                }
            }
        }

        return $query;
    }

    private function visibleCustomers(Request $request, Tenant $tenant, $company)
    {
        $query = Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            return $query->where('branch_id', $active);
        }

        return $query;
    }

    private function visibleSales(Request $request, Tenant $tenant, $company)
    {
        $query = PosSale::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            $query->where('branch_id', $active);
        }

        return $query;
    }

    private function visibleSessions(Request $request, Tenant $tenant, $company)
    {
        $query = PosSession::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            $query->where('branch_id', $active);
        }

        return $query;
    }

    private function visibleHeld(Request $request, Tenant $tenant, $company)
    {
        $query = PosHeldSale::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            $query->where('branch_id',$active);
        }

        return $query;
    }
}
