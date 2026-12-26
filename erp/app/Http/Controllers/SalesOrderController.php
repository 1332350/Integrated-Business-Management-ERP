<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\TaxCode;
use App\Models\Tenant;
use App\Models\UserAccessPolicy;
use App\Services\AuditService;
use App\Services\LocationAccessService;
use App\Services\PermissionService;
use App\Services\SalesOrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SalesOrderController extends Controller
{
    public function __construct(
        private readonly SalesOrderService $orders,
        private readonly LocationAccessService $locations,
        private readonly PermissionService $permissions,
    ) {}

    public function dashboard(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $orders = $this->visibleOrders($request, $tenant, $company);
        $statuses = ['draft', 'pending_approval', 'approved', 'confirmed', 'partially_fulfilled', 'fulfilled', 'cancelled', 'closed'];
        $data = ['tenant' => $tenant, 'company' => $company, 'total' => (clone $orders)->count(), 'recent' => (clone $orders)->latest()->limit(8)->get()];
        foreach ($statuses as $status) {
            $data[$status.'_count'] = (clone $orders)->where('status', $status)->count();
        }
        $data['value_total'] = (clone $orders)->whereNotIn('status', ['cancelled'])->sum('grand_total');

        return view('sales-orders.dashboard', $data);
    }

    public function index(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', Rule::in(['draft', 'pending_approval', 'approved', 'confirmed', 'partially_fulfilled', 'fulfilled', 'cancelled', 'closed'])], 'customer_id' => ['nullable', 'integer'],
        ]);
        $orders = $this->visibleOrders($request, $tenant, $company)->with(['customer', 'branch', 'sourceQuotation'])
            ->when($validated['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->whereRaw('LOWER(sales_order_number) LIKE ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('LOWER(subject) LIKE ?', ['%'.mb_strtolower($search).'%'])))
            ->when(isset($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(isset($validated['customer_id']), fn ($q) => $q->where('customer_id', (int) $validated['customer_id']))
            ->latest()->paginate(20)->withQueryString();
        $customers = $this->visibleCustomers($request, $tenant, $company)->orderBy('name')->get();

        return view('sales-orders.index', compact('tenant', 'company', 'orders', 'customers'));
    }

    public function create(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $customers = $this->visibleCustomers($request, $tenant, $company)->where('status', 'active')->orderBy('name')->get();
        $taxes = TaxCode::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->where('effective_from', '<=', now()->toDateString())->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))->orderBy('code')->get();
        $activeBranch = $this->activeBranch($request, $tenant, $company);

        return view('sales-orders.create', compact('tenant', 'company', 'customers', 'taxes', 'activeBranch'));
    }

    public function store(Request $request)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $this->validateOrder($request, $tenant, $company);
        $customer = $this->visibleCustomers($request, $tenant, $company)->findOrFail($data['customer_id']);
        $branch = $this->activeBranch($request, $tenant, $company);
        if ($branch === null && $data['branch_id']) {
            $branch = Branch::query()->where('company_id', $company->id)->findOrFail($data['branch_id']);
            abort_unless($this->locations->canAccessBranch($request->user(), $tenant, $branch, true), 403);
        }
        $billing = ($data['billing_address_id'] ?? null) ? Customer::query()->find($customer->id)->addresses()->find($data['billing_address_id']) : null;
        $delivery = ($data['delivery_address_id'] ?? null) ? Customer::query()->find($customer->id)->addresses()->find($data['delivery_address_id']) : null;
        $contact = ($data['contact_id'] ?? null) ? Customer::query()->find($customer->id)->contacts()->find($data['contact_id']) : null;
        abort_unless(! $billing || ((int) $billing->tenant_id == $tenant->id && (int) $billing->company_id == $company->id && (int) $billing->customer_id == $customer->id), 404);
        abort_unless(! $delivery || ((int) $delivery->tenant_id == $tenant->id && (int) $delivery->company_id == $company->id && (int) $delivery->customer_id == $customer->id), 404);
        abort_unless(! $contact || ((int) $contact->tenant_id == $tenant->id && (int) $contact->company_id == $company->id && (int) $contact->customer_id == $customer->id), 404);
        $data['billing_address_snapshot'] = $billing?->toArray();
        $data['delivery_address_snapshot'] = $delivery?->toArray();
        $data['contact_snapshot'] = $contact?->toArray();
        $order = $this->orders->createDirect($tenant, $company, $branch, $customer, $request->user(), $data);

        return redirect()->route('sales-orders.show', $order)->with('status', 'Sales Order created.');
    }

    public function convert(Request $request, Quotation $quotation)
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless($this->permissions->allows($request->user(), $tenant, 'sales_orders.convert_quotation'), 403);
        abort_unless($quotation->tenant_id == $tenant->id && $quotation->company_id == $company->id, 404);
        $branch = $this->activeBranch($request, $tenant, $company);
        $order = $this->orders->convertFromQuotation($tenant, $company, $branch, $quotation, $request->user());

        return redirect()->route('sales-orders.show', $order)->with('status', 'Sales Order converted from accepted quotation.');
    }

    public function show(Request $request, SalesOrder $order): View
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        $order->load(['items', 'customer.addresses', 'customer.contacts', 'branch', 'sourceQuotation', 'revisions', 'approvals.actor']);

        return view('sales-orders.show', compact('tenant', 'company', 'order'));
    }

    public function edit(Request $request, SalesOrder $order): View
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        abort_unless(in_array($order->status, ['draft', 'approved', 'confirmed'], true), 422, 'This Sales Order cannot be amended in its current status.');
        $customers = $this->visibleCustomers($request, $tenant, $company)->where('status', 'active')->orderBy('name')->get();
        $taxes = TaxCode::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->get();

        return view('sales-orders.edit', compact('tenant', 'company', 'order', 'customers', 'taxes'));
    }

    public function update(Request $request, SalesOrder $order)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        $data = $this->validateOrder($request, $tenant, $company);
        $branch = $this->activeBranch($request, $tenant, $company) ?? $order->branch;
        if ($order->status !== 'draft') {
            $order = $this->orders->amend($order, $tenant, $company, $branch, $request->user(), $data);

            return redirect()->route('sales-orders.show', $order)->with('status', 'Sales Order amended and revision recorded.');
        }
        $order = $this->orders->update($order, $tenant, $company, $branch, $request->user(), $data);

        return redirect()->route('sales-orders.show', $order)->with('status', 'Draft Sales Order updated.');
    }

    public function destroy(Request $request, SalesOrder $order)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        abort_unless($order->status === 'draft', 422, 'Only draft Sales Orders can be deleted.');
        $old = $order->only(['sales_order_number', 'status', 'grand_total']);
        $order->delete();
        app(AuditService::class)->record($tenant, $request->user(), 'sales_order.deleted', 'sales_orders', null, $old, null);

        return redirect()->route('sales-orders.index')->with('status', 'Draft Sales Order deleted.');
    }

    public function submit(Request $request, SalesOrder $order)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        $this->orders->submit($order, $tenant, $request->user());

        return back()->with('status', 'Sales Order submitted.');
    }

    public function approve(Request $request, SalesOrder $order)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $this->orders->approve($order, $tenant, $request->user(), $data['reason'] ?? null);

        return back()->with('status', 'Sales Order approved.');
    }

    public function reject(Request $request, SalesOrder $order)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->orders->reject($order, $tenant, $request->user(), $data['reason']);

        return back()->with('status', 'Sales Order rejected and cancelled.');
    }

    public function action(Request $request, SalesOrder $order, string $action)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        abort_unless(in_array($action, ['confirm', 'cancel', 'close', 'amend'], true), 404);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $this->orders->transition($order, $tenant, $request->user(), $action, $data['reason'] ?? null);

        return back()->with('status', 'Sales Order status updated.');
    }

    public function amend(Request $request, SalesOrder $order)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        $data = $this->validateOrder($request, $tenant, $company);
        $branch = $this->activeBranch($request, $tenant, $company) ?? $order->branch;
        $order = $this->orders->amend($order, $tenant, $company, $branch, $request->user(), $data);

        return redirect()->route('sales-orders.show', $order)->with('status', 'Sales Order amended and revision recorded.');
    }

    public function print(Request $request, SalesOrder $order)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        $order->load(['items', 'customer.addresses', 'customer.contacts', 'branch', 'sourceQuotation']);
        app(AuditService::class)->record($tenant, $request->user(), 'sales_order.printed', 'sales_orders', $order, null, ['sales_order_number' => $order->sales_order_number]);

        return response()->view('sales-orders.print', compact('tenant', 'company', 'order'), 200, ['Content-Type' => 'text/html']);
    }

    public function pdf(Request $request, SalesOrder $order)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureOrder($request, $tenant, $company, $order);
        $order->load(['items', 'customer.addresses', 'customer.contacts', 'branch', 'sourceQuotation']);
        app(AuditService::class)->record($tenant, $request->user(), 'sales_order.pdf_generated', 'sales_orders', $order, null, ['sales_order_number' => $order->sales_order_number]);
        $settings = $order->document_settings_snapshot ?? [];

        return Pdf::loadView('sales-orders.print', compact('tenant', 'company', 'order'))->setPaper($settings['pdf_paper'] ?? 'A4', strtolower($settings['pdf_orientation'] ?? 'portrait'))->download($order->sales_order_number.'.pdf');
    }

    public function approvals(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless($this->permissions->allows($request->user(), $tenant, 'sales_orders.approve'), 403);
        $orders = $this->visibleOrders($request, $tenant, $company)->where('status', 'pending_approval')->with(['customer', 'branch', 'approvals.actor'])->latest()->paginate(20);

        return view('sales-orders.approvals', compact('tenant', 'company', 'orders'));
    }

    public function reports(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $validated = $request->validate([
            'report' => ['nullable', Rule::in(['register', 'customer', 'status', 'date', 'delivery', 'value', 'conversion', 'pending'])],
            'status' => ['nullable', Rule::in(['draft', 'pending_approval', 'approved', 'confirmed', 'partially_fulfilled', 'fulfilled', 'cancelled', 'closed'])],
            'customer_id' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $orders = $this->visibleOrders($request, $tenant, $company)->with(['customer', 'branch', 'sourceQuotation'])
            ->when(isset($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(isset($validated['customer_id']), fn ($q) => $q->where('customer_id', (int) $validated['customer_id']))
            ->when(isset($validated['from']), fn ($q) => $q->whereDate('order_date', '>=', $validated['from']))
            ->when(isset($validated['to']), fn ($q) => $q->whereDate('order_date', '<=', $validated['to']))
            ->latest()->paginate(30)->withQueryString();
        $customers = $this->visibleCustomers($request, $tenant, $company)->orderBy('name')->get();

        return view('sales-orders.reports', array_merge(compact('tenant', 'company', 'orders', 'customers'), ['report' => $validated['report'] ?? 'register']));
    }

    private function validateOrder(Request $request, Tenant $tenant, $company): array
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'], 'branch_id' => ['nullable', 'integer'], 'customer_reference' => ['nullable', 'string', 'max:100'],
            'subject' => ['nullable', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'], 'order_date' => ['required', 'date'],
            'requested_delivery_date' => ['nullable', 'date'], 'expected_delivery_date' => ['nullable', 'date', 'after_or_equal:requested_delivery_date'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'exchange_rate' => ['required', 'numeric', 'min:0.00000001', 'decimal:0,8'],
            'billing_address_id' => ['nullable', 'integer'], 'delivery_address_id' => ['nullable', 'integer'], 'contact_id' => ['nullable', 'integer'],
            'payment_terms' => ['nullable', 'string', 'max:5000'], 'delivery_terms' => ['nullable', 'string', 'max:5000'], 'delivery_instructions' => ['nullable', 'string', 'max:5000'],
            'internal_notes' => ['nullable', 'string', 'max:5000'], 'customer_notes' => ['nullable', 'string', 'max:5000'],
            'document_discount_type' => ['required', Rule::in(['fixed', 'percent'])], 'discount_amount' => ['required', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'], 'items.*.description' => ['required', 'string', 'max:255'], 'items.*.item_code' => ['nullable', 'string', 'max:100'],
            'items.*.product_id' => ['nullable', 'integer'], 'items.*.unit' => ['required', 'string', 'max:32'], 'items.*.quantity' => ['required', 'numeric', 'min:0.0001', 'decimal:0,4'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,4'], 'items.*.discount_type' => ['required', Rule::in(['fixed', 'percent'])],
            'items.*.discount_value' => ['required', 'numeric', 'min:0'], 'items.*.tax_code_id' => ['nullable', 'integer'],
        ]);
        $data['currency'] = strtoupper($data['currency']);
        foreach ($data['items'] as $item) {
            if (! empty($item['tax_code_id']) && ! TaxCode::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->whereKey($item['tax_code_id'])->where('is_active', true)->where('effective_from', '<=', now()->toDateString())->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))->exists()) {
                throw ValidationException::withMessages(['items' => 'A selected tax code is invalid or expired.']);
            }
        }
        if (! empty($data['branch_id'])) {
            $branch = Branch::query()->where('company_id', $company->id)->whereKey($data['branch_id'])->first();
            if (! $branch) {
                throw ValidationException::withMessages(['branch_id' => 'The selected branch is invalid.']);
            }
        }

        return $data;
    }

    private function scope(Request $request): array
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $company = $tenant->companies()->orderBy('company_code')->first();
        abort_unless($company !== null, 404, 'Create a company profile before using Sales Orders.');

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

    private function visibleOrders(Request $request, Tenant $tenant, $company)
    {
        $query = SalesOrder::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);

        return $this->applyBranchVisibility($request, $tenant, $query);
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

    private function ensureOrder(Request $request, Tenant $tenant, $company, SalesOrder $order): void
    {
        abort_unless((int) $order->tenant_id == (int) $tenant->id && (int) $order->company_id == (int) $company->id, 404);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            abort_unless($order->branch_id !== null && (int) $order->branch_id == $active, 404);
        } else {
            $user = $request->user();
            if (! $this->locations->isOwner($tenant, $user)) {
                $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
                if (! $policy?->all_branches) {
                    abort_unless($order->branch_id !== null && DB::table('user_branch_access')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('branch_id', $order->branch_id)->exists(), 404);
                }
            }
        }
    }
}
