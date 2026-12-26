<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\SalesOrder;
use App\Models\TaxCode;
use App\Models\Tenant;
use App\Models\UserAccessPolicy;
use App\Services\AuditService;
use App\Services\InvoiceService;
use App\Services\LocationAccessService;
use App\Services\PermissionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $invoices, private readonly LocationAccessService $locations, private readonly PermissionService $permissions) {}

    public function dashboard(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $invoices = $this->visibleInvoices($request, $tenant, $company);
        $data = ['tenant' => $tenant, 'company' => $company, 'total' => (clone $invoices)->count(), 'recent' => (clone $invoices)->latest()->limit(8)->get(), 'value_total' => (clone $invoices)->whereIn('status', ['issued', 'partially_paid', 'paid', 'overdue'])->sum('grand_total')];
        foreach (['draft', 'issued', 'partially_paid', 'paid', 'overdue', 'cancelled', 'credited'] as $status) {
            $data[$status.'_count'] = (clone $invoices)->where('status', $status)->count();
        }

        return view('invoices.dashboard', $data);
    }

    public function index(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', Rule::in(['draft', 'pending_approval', 'approved', 'issued', 'partially_paid', 'paid', 'overdue', 'partially_credited', 'credited', 'cancelled'])], 'customer_id' => ['nullable', 'integer']]);
        $invoices = $this->visibleInvoices($request, $tenant, $company)->with(['customer', 'branch', 'salesOrder'])->when($validated['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->whereRaw('LOWER(invoice_number) LIKE ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('LOWER(reference_number) LIKE ?', ['%'.mb_strtolower($search).'%'])))->when(isset($validated['status']), fn ($q) => $q->where('status', $validated['status']))->when(isset($validated['customer_id']), fn ($q) => $q->where('customer_id', (int) $validated['customer_id']))->latest()->paginate(20)->withQueryString();
        $customers = $this->visibleCustomers($request, $tenant, $company)->orderBy('name')->get();

        return view('invoices.index', compact('tenant', 'company', 'invoices', 'customers'));
    }

    public function create(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $customers = $this->visibleCustomers($request, $tenant, $company)->where('status', 'active')->orderBy('name')->get();
        $taxes = TaxCode::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->where('effective_from', '<=', now()->toDateString())->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))->get();
        $activeBranch = $this->activeBranch($request, $tenant, $company);

        return view('invoices.create', compact('tenant', 'company', 'customers', 'taxes', 'activeBranch'));
    }

    public function store(Request $request)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate([
            'customer_id' => ['required', 'integer'], 'branch_id' => ['nullable', 'integer'], 'invoice_date' => ['required', 'date'], 'due_date' => ['required', 'date', 'after_or_equal:invoice_date'], 'reference_number' => ['nullable', 'string', 'max:100'], 'currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'exchange_rate' => ['required', 'numeric', 'decimal:0,8', 'min:0.00000001'], 'terms' => ['nullable', 'string', 'max:5000'], 'notes' => ['nullable', 'string', 'max:5000'], 'document_discount_type' => ['required', Rule::in(['fixed', 'percent'])], 'discount_amount' => ['required', 'numeric', 'min:0'], 'items' => ['required', 'array', 'min:1'], 'items.*.description' => ['required', 'string', 'max:255'], 'items.*.item_code' => ['nullable', 'string', 'max:100'], 'items.*.unit' => ['required', 'string', 'max:32'], 'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001'], 'items.*.unit_price' => ['required', 'numeric', 'decimal:0,4', 'min:0'], 'items.*.discount_type' => ['required', Rule::in(['fixed', 'percent'])], 'items.*.discount_value' => ['required', 'numeric', 'min:0'], 'items.*.tax_code_id' => ['nullable', 'integer'],
        ]);
        $customer = $this->visibleCustomers($request, $tenant, $company)->findOrFail($data['customer_id']);
        $branch = $this->activeBranch($request, $tenant, $company);
        if ($branch === null && ($data['branch_id'] ?? null)) {
            $branch = Branch::query()->where('company_id', $company->id)->findOrFail($data['branch_id']);
            abort_unless($this->locations->canAccessBranch($request->user(), $tenant, $branch, true), 403);
        }
        $invoice = $this->invoices->createDirect($tenant, $company, $branch, $customer, $request->user(), $data);

        return redirect()->route('invoices.show', $invoice)->with('status', 'Invoice created.');
    }

    public function convert(Request $request, SalesOrder $order)
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless($this->permissions->allows($request->user(), $tenant, 'invoices.convert_sales_order'), 403);
        abort_unless($order->tenant_id == $tenant->id && $order->company_id == $company->id, 404);
        $branch = $this->activeBranch($request, $tenant, $company);
        $data = $request->validate(['allocations' => ['required', 'array', 'min:1'], 'allocations.*.sales_order_item_id' => ['required', 'integer'], 'allocations.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001']]);
        $invoice = $this->invoices->convertSalesOrder($tenant, $company, $branch, $order, $request->user(), $data['allocations']);

        return redirect()->route('invoices.show', $invoice)->with('status', 'Sales Order converted to invoice.');
    }

    public function show(Request $request, Invoice $invoice): View
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureInvoice($request, $tenant, $company, $invoice);
        $invoice->load(['items', 'customer', 'salesOrder', 'branch', 'revisions', 'statusHistories', 'allocations.payment', 'adjustments']);

        return view('invoices.show', compact('tenant', 'company', 'invoice'));
    }

    public function submit(Request $request, Invoice $invoice)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureInvoice($request, $tenant, $company, $invoice);
        $this->invoices->submit($invoice, $tenant, $request->user());

        return back()->with('status', 'Invoice submitted.');
    }

    public function approvals(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless($this->permissions->allows($request->user(), $tenant, 'invoices.approve'), 403);
        $invoices = $this->visibleInvoices($request, $tenant, $company)->where('status', 'pending_approval')->with(['customer', 'branch', 'approvals.actor'])->latest()->paginate(20);

        return view('invoices.approvals', compact('tenant', 'company', 'invoices'));
    }

    public function approve(Request $request, Invoice $invoice)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureInvoice($request, $tenant, $company, $invoice);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $this->invoices->approveInvoice($invoice, $tenant, $request->user(), $data['reason'] ?? null);

        return back()->with('status', 'Invoice approved.');
    }

    public function reject(Request $request, Invoice $invoice)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureInvoice($request, $tenant, $company, $invoice);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->invoices->rejectInvoice($invoice, $tenant, $request->user(), $data['reason']);

        return back()->with('status', 'Invoice rejected.');
    }

    public function submitAdjustment(Request $request, InvoiceAdjustment $adjustment)
    {
        [$tenant,$company] = $this->scope($request);
        $this->invoices->submitAdjustment($adjustment, $tenant, $request->user());

        return back()->with('status', 'Adjustment submitted.');
    }

    public function approveAdjustment(Request $request, InvoiceAdjustment $adjustment)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $this->invoices->approveAdjustment($adjustment, $tenant, $request->user(), $data['reason'] ?? null);

        return back()->with('status', 'Adjustment approved.');
    }

    public function rejectAdjustment(Request $request, InvoiceAdjustment $adjustment)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->invoices->rejectAdjustment($adjustment, $tenant, $request->user(), $data['reason']);

        return back()->with('status', 'Adjustment rejected.');
    }

    public function postAdjustment(Request $request, InvoiceAdjustment $adjustment)
    {
        [$tenant,$company] = $this->scope($request);
        $this->invoices->postAdjustment($adjustment, $tenant, $request->user());

        return back()->with('status', 'Adjustment posted.');
    }

    public function cancelAdjustment(Request $request, InvoiceAdjustment $adjustment)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $this->invoices->cancelAdjustment($adjustment, $tenant, $request->user(), $data['reason'] ?? '');

        return back()->with('status', 'Adjustment cancelled.');
    }

    public function issue(Request $request, Invoice $invoice)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureInvoice($request, $tenant, $company, $invoice);
        $this->invoices->issue($invoice, $tenant, $request->user());

        return back()->with('status', 'Invoice issued.');
    }

    public function cancel(Request $request, Invoice $invoice)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureInvoice($request, $tenant, $company, $invoice);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        abort_unless($this->permissions->allows($request->user(), $tenant, 'invoices.cancel'), 403);
        $this->invoices->cancelInvoice($invoice, $tenant, $request->user(), $data['reason']);

        return back()->with('status', 'Invoice cancelled.');
    }

    public function print(Request $request, Invoice $invoice)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureInvoice($request, $tenant, $company, $invoice);
        $invoice->load(['items', 'customer', 'branch', 'salesOrder']);
        app(AuditService::class)->record($tenant, $request->user(), 'invoice.printed', 'invoices', $invoice, null, ['invoice_number' => $invoice->invoice_number]);

        return response()->view('invoices.print', compact('tenant', 'company', 'invoice'), 200, ['Content-Type' => 'text/html']);
    }

    public function pdf(Request $request, Invoice $invoice)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureInvoice($request, $tenant, $company, $invoice);
        $invoice->load(['items', 'customer', 'branch', 'salesOrder']);
        app(AuditService::class)->record($tenant, $request->user(), 'invoice.pdf_generated', 'invoices', $invoice, null, ['invoice_number' => $invoice->invoice_number]);
        $settings = $invoice->document_settings_snapshot ?? [];

        return Pdf::loadView('invoices.print', compact('tenant', 'company', 'invoice'))->setPaper($settings['pdf_paper'] ?? 'A4', strtolower($settings['pdf_orientation'] ?? 'portrait'))->download($invoice->invoice_number.'.pdf');
    }

    public function createAdjustment(Request $request, Invoice $invoice)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureInvoice($request, $tenant, $company, $invoice);
        $data = $request->validate(['adjustment_type' => ['required', Rule::in(['credit_note', 'debit_note'])], 'amount' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001'], 'reason' => ['required', 'string', 'max:1000']]);
        $this->invoices->createAdjustment($invoice, $tenant, $request->user(), $data['adjustment_type'], $data['reason'], $data['amount']);

        return back()->with('status', 'Invoice adjustment created.');
    }

    public function reports(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $invoices = $this->visibleInvoices($request, $tenant, $company)->with(['customer', 'branch'])->latest()->paginate(30);
        $customers = $this->visibleCustomers($request, $tenant, $company)->orderBy('name')->get();

        return view('invoices.reports', compact('tenant', 'company', 'invoices', 'customers'));
    }

    private function scope(Request $request): array
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $company = $tenant->companies()->orderBy('company_code')->first();
        abort_unless($company !== null, 404, 'Create a company profile before using invoices.');

        return [$tenant, $company];
    }

    private function activeBranch(Request $request, Tenant $tenant, $company): ?Branch
    {
        $id = (int) $request->session()->get('active_branch_id');
        if (! $id) {
            return null;
        }
        $branch = Branch::query()->where('company_id', $company->id)->find($id);
        if ($branch) {
            abort_unless($this->locations->canAccessBranch($request->user(), $tenant, $branch, false), 403);
        }

        return $branch;
    }

    private function visibleCustomers(Request $request, Tenant $tenant, $company)
    {
        $query = Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            return $query->where('branch_id', $active);
        }

        return $this->applyBranchVisibility($request, $tenant, $query);
    }

    private function visibleInvoices(Request $request, Tenant $tenant, $company)
    {
        return $this->applyBranchVisibility($request, $tenant, Invoice::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id));
    }

    private function applyBranchVisibility(Request $request, Tenant $tenant, $query)
    {
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            return $query->where('branch_id', $active);
        }
        $user = $request->user();
        if ($this->locations->isOwner($tenant, $user)) {
            return $query;
        }
        $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
        if ($policy?->all_branches) {
            return $query;
        }
        $ids = DB::table('user_branch_access')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->pluck('branch_id');

        return $query->whereIn('branch_id', $ids);
    }

    private function ensureInvoice(Request $request, Tenant $tenant, $company, Invoice $invoice): void
    {
        abort_unless((int) $invoice->tenant_id == (int) $tenant->id && (int) $invoice->company_id == (int) $company->id, 404);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            abort_unless($invoice->branch_id !== null && (int) $invoice->branch_id == $active, 404);
        }
    }
}
