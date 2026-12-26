<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Services\AuditService;
use App\Services\InvoiceService;
use App\Services\LocationAccessService;
use App\Services\PermissionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(private readonly InvoiceService $invoices, private readonly LocationAccessService $locations, private readonly PermissionService $permissions) {}

    public function index(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $payments = CustomerPayment::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->with(['customer', 'allocations.invoice'])->latest()->paginate(20);

        return view('payments.index', compact('tenant', 'company', 'payments'));
    }

    public function create(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $customers = Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('status', 'active')->orderBy('name')->get();
        $invoices = Invoice::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->whereIn('status', ['issued', 'partially_paid', 'overdue'])->with('customer')->orderBy('due_date')->get();

        return view('payments.create', compact('tenant', 'company', 'customers', 'invoices'));
    }

    public function store(Request $request)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate([
            'customer_id' => ['required', 'integer'], 'branch_id' => ['nullable', 'integer'], 'payment_date' => ['required', 'date'], 'method' => ['required', 'in:cash,bank_transfer,cheque,card,other'],
            'reference' => ['nullable', 'string', 'max:100'], 'bank_reference' => ['nullable', 'string', 'max:100'], 'amount' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001'], 'currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'notes' => ['nullable', 'string', 'max:5000'],
            'allocations' => ['nullable', 'array'], 'allocations.*.invoice_id' => ['required', 'integer'], 'allocations.*.amount' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001'],
        ]);
        $customer = Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->findOrFail($data['customer_id']);
        $branch = null;
        if (! empty($data['branch_id'])) {
            $branch = Branch::query()->where('company_id', $company->id)->findOrFail($data['branch_id']);
            abort_unless($this->locations->canAccessBranch($request->user(), $tenant, $branch, false), 403);
        }
        $payment = $this->invoices->recordPayment($tenant, $company, $branch, $customer, $request->user(), $data);

        return redirect()->route('payments.show', $payment)->with('status', 'Payment recorded.');
    }

    public function show(Request $request, CustomerPayment $payment): View
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $payment->tenant_id == (int) $tenant->id && (int) $payment->company_id == (int) $company->id, 404);
        $payment->load(['customer', 'allocations.invoice', 'advanceAllocations']);

        return view('payments.show', compact('tenant', 'company', 'payment'));
    }

    public function reverse(Request $request, CustomerPayment $payment)
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $payment->tenant_id == $tenant->id && (int) $payment->company_id == $company->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->invoices->reversePayment($payment, $tenant, $request->user(), $data['reason']);

        return back()->with('status', 'Payment reversed.');
    }

    public function receipt(Request $request, CustomerPayment $payment)
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $payment->tenant_id == $tenant->id && (int) $payment->company_id == $company->id, 404);
        $payment->load(['customer', 'allocations.invoice']);
        app(AuditService::class)->record($tenant, $request->user(), 'payment.receipt_generated', 'payments', $payment, null, ['payment_number' => $payment->payment_number]);

        return Pdf::loadView('payments.receipt', compact('tenant', 'company', 'payment'))->setPaper('A4', 'portrait')->download($payment->payment_number.'.pdf');
    }

    private function scope(Request $request): array
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $company = $tenant->companies()->orderBy('company_code')->first();
        abort_unless($company !== null, 404);

        return [$tenant, $company];
    }
}
