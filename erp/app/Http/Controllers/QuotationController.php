<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\TaxCode;
use App\Models\Tenant;
use App\Models\UserAccessPolicy;
use App\Services\AuditService;
use App\Services\LocationAccessService;
use App\Services\PermissionService;
use App\Services\QuotationService;
use App\Services\TenantContextService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class QuotationController extends Controller
{
    public function __construct(
        private readonly QuotationService $quotations,
        private readonly TenantContextService $tenants,
        private readonly LocationAccessService $locations,
        private readonly PermissionService $permissions,
    ) {}

    public function dashboard(Request $request): View
    {
        [$tenant, $company] = $this->scope($request);
        $quotations = $this->visibleQuotations($request, $tenant, $company);
        $statuses = ['draft', 'pending_approval', 'approved', 'sent', 'accepted', 'rejected', 'expired', 'cancelled'];
        $data = ['tenant' => $tenant, 'company' => $company, 'total' => (clone $quotations)->count(), 'recent' => (clone $quotations)->latest()->limit(8)->get()];
        foreach ($statuses as $status) {
            $data[$status.'_count'] = (clone $quotations)->where('status', $status)->count();
        }
        $data['value_total'] = (clone $quotations)->where('status', 'accepted')->sum('grand_total');
        $sent = (clone $quotations)->whereIn('status', ['accepted', 'rejected'])->count();
        $data['acceptance_rate'] = $sent ? round(((clone $quotations)->where('status', 'accepted')->count() / $sent) * 100, 2) : 0;

        return view('quotations.dashboard', $data);
    }

    public function index(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['draft', 'pending_approval', 'approved', 'sent', 'accepted', 'rejected', 'expired', 'cancelled'])],
            'customer_id' => ['nullable', 'integer'],
        ]);
        $quotations = $this->visibleQuotations($request, $tenant, $company)
            ->with(['customer', 'branch'])
            ->when($validated['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->whereRaw('LOWER(quotation_number) LIKE ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('LOWER(subject) LIKE ?', ['%'.mb_strtolower($search).'%'])))
            ->when(isset($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(isset($validated['customer_id']), fn ($q) => $q->where('customer_id', (int) $validated['customer_id']))
            ->latest()->paginate(20)->withQueryString();
        $customers = $this->visibleCustomers($request, $tenant, $company)->orderBy('name')->get();

        return view('quotations.index', compact('tenant', 'company', 'quotations', 'customers'));
    }

    public function create(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $customers = $this->visibleCustomers($request, $tenant, $company)->where('status', 'active')->orderBy('name')->get();
        $taxes = TaxCode::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->where('effective_from', '<=', now()->toDateString())->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))->orderBy('code')->get();
        $activeBranch = $this->activeBranch($request, $tenant, $company);

        return view('quotations.create', compact('tenant', 'company', 'customers', 'taxes', 'activeBranch'));
    }

    public function store(Request $request)
    {
        [$tenant,$company] = $this->scope($request);
        $data = $this->validateQuotation($request, $tenant, $company);
        $customer = $this->visibleCustomers($request, $tenant, $company)->findOrFail($data['customer_id']);
        $branch = $this->activeBranch($request, $tenant, $company);
        if ($branch === null && $data['branch_id']) {
            $branch = Branch::query()->where('company_id', $company->id)->findOrFail($data['branch_id']);
            abort_unless($this->locations->canAccessBranch($request->user(), $tenant, $branch, false), 403);
        }
        $quotation = $this->quotations->create($tenant, $company, $branch, $customer, $request->user(), $data);

        return redirect()->route('quotations.show', $quotation)->with('status', 'Quotation created.');
    }

    public function show(Request $request, Quotation $quotation): View
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        $quotation->load(['items', 'customer.addresses', 'customer.contacts', 'revisions', 'approvals.actor', 'conversionHistories', 'branch']);

        return view('quotations.show', compact('tenant', 'company', 'quotation'));
    }

    public function edit(Request $request, Quotation $quotation): View
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        abort_unless($quotation->status === 'draft', 422, 'Only draft quotations can be edited.');
        $customers = $this->visibleCustomers($request, $tenant, $company)->where('status', 'active')->orderBy('name')->get();
        $taxes = TaxCode::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->where('effective_from', '<=', now()->toDateString())->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))->get();
        $activeBranch = $this->activeBranch($request, $tenant, $company);

        return view('quotations.edit', compact('tenant', 'company', 'quotation', 'customers', 'taxes', 'activeBranch'));
    }

    public function update(Request $request, Quotation $quotation)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        $data = $this->validateQuotation($request, $tenant, $company);
        $branch = $this->activeBranch($request, $tenant, $company) ?? $quotation->branch;
        $quotation = $this->quotations->update($quotation, $tenant, $company, $branch, $request->user(), $data);

        return redirect()->route('quotations.show', $quotation)->with('status', 'Draft quotation updated.');
    }

    public function destroy(Request $request, Quotation $quotation)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        abort_unless($quotation->status === 'draft', 422, 'Only draft quotations can be deleted.');
        $old = $quotation->only(['quotation_number', 'status', 'grand_total']);
        $quotation->delete();
        app(AuditService::class)->record($tenant, $request->user(), 'quotation.deleted', 'quotations', null, $old, null);

        return redirect()->route('quotations.index')->with('status', 'Draft quotation deleted.');
    }

    public function submit(Request $request, Quotation $quotation)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        $this->quotations->submit($quotation, $tenant, $request->user());

        return back()->with('status', 'Quotation submitted.');
    }

    public function approve(Request $request, Quotation $quotation)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $this->quotations->approve($quotation, $tenant, $request->user(), $validated['reason'] ?? null);

        return back()->with('status', 'Quotation approved.');
    }

    public function reject(Request $request, Quotation $quotation)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->quotations->reject($quotation, $tenant, $request->user(), $validated['reason']);

        return back()->with('status', 'Quotation rejected.');
    }

    public function action(Request $request, Quotation $quotation, string $action)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        abort_unless(in_array($action, ['send', 'accept', 'cancel', 'expire'], true), 404);
        $this->quotations->transition($quotation, $tenant, $request->user(), $action);

        return back()->with('status', 'Quotation status updated.');
    }

    public function revise(Request $request, Quotation $quotation)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        $branch = $this->activeBranch($request, $tenant, $company) ?? $quotation->branch;
        $revision = $this->quotations->revise($quotation, $tenant, $company, $branch, $request->user());

        return redirect()->route('quotations.edit', $revision)->with('status', 'Revision created.');
    }

    public function print(Request $request, Quotation $quotation): Response
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        $quotation->load(['items', 'customer.addresses', 'customer.contacts', 'branch']);
        app(AuditService::class)->record($tenant, $request->user(), 'quotation.printed', 'quotations', $quotation, null, ['quotation_number' => $quotation->quotation_number]);

        return response()->view('quotations.print', compact('tenant', 'company', 'quotation'), 200, ['Content-Type' => 'text/html']);
    }

    public function pdf(Request $request, Quotation $quotation)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        $quotation->load(['items', 'customer.addresses', 'customer.contacts', 'branch']);
        app(AuditService::class)->record($tenant, $request->user(), 'quotation.pdf_generated', 'quotations', $quotation, null, ['quotation_number' => $quotation->quotation_number]);
        $settings = $quotation->document_settings_snapshot ?? [];
        $paper = $settings['pdf_paper'] ?? 'A4';
        $orientation = $settings['pdf_orientation'] ?? 'portrait';

        return Pdf::loadView('quotations.print', compact('tenant', 'company', 'quotation'))
            ->setPaper($paper, strtolower($orientation))
            ->download($quotation->quotation_number.'.pdf');
    }

    public function convert(Request $request, Quotation $quotation)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureQuotation($request, $tenant, $company, $quotation);
        $history = $this->quotations->prepareSalesOrderConversion($quotation, $tenant, $request->user());

        return back()->with('status', 'Accepted quotation prepared for future Sales Order conversion.');
    }

    public function approvals(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless($this->permissions->allows($request->user(), $tenant, 'quotations.approve'), 403);
        $quotations = $this->visibleQuotations($request, $tenant, $company)->where('status', 'pending_approval')->with(['customer', 'branch', 'approvals.actor'])->latest()->paginate(20);

        return view('quotations.approvals', compact('tenant', 'company', 'quotations'));
    }

    public function reports(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $validated = $request->validate([
            'report' => ['nullable', Rule::in(['register', 'customer', 'status', 'expiring', 'accepted_rejected', 'value'])],
            'status' => ['nullable', Rule::in(['draft', 'pending_approval', 'approved', 'sent', 'accepted', 'rejected', 'expired', 'cancelled'])],
            'customer_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $quotations = $this->visibleQuotations($request, $tenant, $company)
            ->with(['customer', 'branch'])
            ->when(isset($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(isset($validated['customer_id']), fn ($q) => $q->where('customer_id', (int) $validated['customer_id']))
            ->when(isset($validated['from']), fn ($q) => $q->whereDate('quotation_date', '>=', $validated['from']))
            ->when(isset($validated['to']), fn ($q) => $q->whereDate('quotation_date', '<=', $validated['to']))
            ->when(($validated['report'] ?? null) === 'expiring', fn ($q) => $q->where('status', 'sent')->whereDate('valid_until', '>=', now()->toDateString())->whereDate('valid_until', '<=', now()->addDays(30)->toDateString()))
            ->latest()->paginate(30)->withQueryString();
        $customers = $this->visibleCustomers($request, $tenant, $company)->orderBy('name')->get();

        return view('quotations.reports', array_merge(compact('tenant', 'company', 'quotations', 'customers'), ['report' => $validated['report'] ?? 'register']));
    }

    private function validateQuotation(Request $request, Tenant $tenant, $company): array
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'quotation_date' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after_or_equal:quotation_date'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'exchange_rate' => ['required', 'numeric', 'min:0.00000001', 'decimal:0,8'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'subject' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'payment_terms' => ['nullable', 'string', 'max:5000'],
            'delivery_terms' => ['nullable', 'string', 'max:5000'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
            'customer_notes' => ['nullable', 'string', 'max:5000'],
            'document_discount_type' => ['required', Rule::in(['fixed', 'percent'])],
            'discount_amount' => ['required', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.item_code' => ['nullable', 'string', 'max:100'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit' => ['required', 'string', 'max:32'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001', 'decimal:0,4'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.discount_type' => ['required', Rule::in(['fixed', 'percent'])],
            'items.*.discount_value' => ['required', 'numeric', 'min:0'],
            'items.*.tax_code_id' => ['nullable', 'integer'],
        ]);
        $data['currency'] = strtoupper($data['currency']);
        foreach ($data['items'] as $item) {
            if (! empty($item['tax_code_id'])) {
                $valid = TaxCode::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->whereKey($item['tax_code_id'])->where('is_active', true)->where('effective_from', '<=', now()->toDateString())->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))->exists();
                if (! $valid) {
                    throw ValidationException::withMessages(['items' => 'A selected tax code is invalid or expired.']);
                }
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
        abort_unless($company !== null, 404, 'Create a company profile before using quotations.');

        return [$tenant, $company];
    }

    private function activeBranch(Request $request, Tenant $tenant, $company): ?Branch
    {
        $branchId = (int) $request->session()->get('active_branch_id');
        if ($branchId === 0) {
            return null;
        }
        $branch = Branch::query()->where('company_id', $company->id)->find($branchId);
        if ($branch) {
            abort_unless($this->locations->canAccessBranch($request->user(), $tenant, $branch, false), 403);
        }

        return $branch;
    }

    private function visibleQuotations(Request $request, Tenant $tenant, $company)
    {
        $query = Quotation::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);

        return $this->applyBranchVisibility($request, $tenant, $query);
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

    private function ensureQuotation(Request $request, Tenant $tenant, $company, Quotation $quotation): void
    {
        abort_unless((int) $quotation->tenant_id == (int) $tenant->id && (int) $quotation->company_id == (int) $company->id, 404);
        $active = (int) $request->session()->get('active_branch_id');
        if ($active > 0) {
            abort_unless($quotation->branch_id !== null && (int) $quotation->branch_id == $active, 404);
        } else {
            $user = $request->user();
            if (! $this->locations->isOwner($tenant, $user)) {
                $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
                if (! $policy?->all_branches) {
                    abort_unless($quotation->branch_id !== null && DB::table('user_branch_access')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('branch_id', $quotation->branch_id)->exists(), 404);
                }
            }
        }
    }
}
