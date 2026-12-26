<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\DocumentNumberSequence;
use App\Models\FinancialPeriod;
use App\Models\FinancialSetting;
use App\Models\TaxCode;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditService;
use App\Services\PermissionService;
use App\Services\SystemConfigurationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SystemConfigurationController extends Controller
{
    public function __construct(
        private readonly SystemConfigurationService $configuration,
        private readonly PermissionService $permissions,
    ) {}

    public function index(Request $request): View
    {
        [$tenant, $company] = $this->scope($request);
        $activeBranchId = (int) $request->session()->get('active_branch_id');
        $branch = $activeBranchId > 0
            ? Branch::query()->where('company_id', $company->id)->find($activeBranchId)
            : null;

        $financial = FinancialSetting::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id)
            ->first();
        $taxCodes = TaxCode::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id)
            ->orderBy('effective_from')
            ->get();
        $periods = FinancialPeriod::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id)
            ->orderByDesc('starts_at')
            ->get();
        $sequences = DocumentNumberSequence::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id)
            ->when($branch, fn ($query) => $query->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch->id)))
            ->orderBy('document_type')
            ->get();

        $documentTypes = $this->documentTypes();
        $regional = $this->configuration->setting($tenant, $company, $branch, 'regional', 'regional') ?? [];
        $documentSettings = $this->configuration->setting($tenant, $company, $branch, 'documents', 'documents') ?? [];
        $pos = $this->configuration->setting($tenant, $company, $branch, 'pos', 'pos') ?? [];
        $security = $this->configuration->setting($tenant, $company, null, 'security', 'security') ?? [];
        $quotationApproval = $this->configuration->setting($tenant, $company, $branch, 'quotations', 'approval') ?? [];
        $salesOrderApproval = $this->configuration->setting($tenant, $company, $branch, 'sales_orders', 'approval') ?? [];
        $invoiceApproval = $this->configuration->setting($tenant, $company, $branch, 'invoices', 'approval') ?? [];
        $approvers = User::query()
            ->whereHas('tenantMemberships', fn ($query) => $query->where('tenant_id', $tenant->id)->where('status', 'active'))
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user) => $this->permissions->allows($user, $tenant, 'quotations.approve')
                || $this->permissions->allows($user, $tenant, 'sales_orders.approve')
                || $this->permissions->allows($user, $tenant, 'invoices.approve'))
            ->values();

        return view('system-settings.index', compact(
            'tenant',
            'company',
            'branch',
            'financial',
            'taxCodes',
            'periods',
            'sequences',
            'documentTypes',
            'regional',
            'documentSettings',
            'pos',
            'security',
            'quotationApproval',
            'approvers',
            'salesOrderApproval',
            'invoiceApproval',
        ));
    }

    public function saveFinancial(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        $validated = $request->validate([
            'financial_year_start_month' => ['required', 'integer', 'between:1,12'],
            'financial_year_start_day' => ['required', 'integer', 'between:1,31'],
            'financial_year_end_month' => ['required', 'integer', 'between:1,12'],
            'financial_year_end_day' => ['required', 'integer', 'between:1,31'],
            'base_currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'supported_currencies' => ['required', 'array', 'min:1'],
            'supported_currencies.*' => ['required', 'regex:/^[A-Z]{3}$/', 'distinct'],
            'decimal_precision' => ['required', 'integer', 'between:0,6'],
            'number_format' => ['required', 'in:thousands,plain'],
            'period_lock_enabled' => ['sometimes', 'boolean'],
        ]);
        $validated['base_currency'] = strtoupper($validated['base_currency']);
        $validated['supported_currencies'] = array_values(array_unique(array_map('strtoupper', $validated['supported_currencies'])));
        $validated['period_lock_enabled'] = $request->boolean('period_lock_enabled');

        DB::transaction(function () use ($tenant, $company, $validated, $audit, $request): void {
            $old = FinancialSetting::query()
                ->where('tenant_id', $tenant->id)
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->first();
            if ($old && $old->base_currency !== $validated['base_currency']) {
                throw ValidationException::withMessages([
                    'base_currency' => 'The historical base currency cannot be changed after financial configuration is created.',
                ]);
            }
            $financial = FinancialSetting::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'company_id' => $company->id],
                $validated,
            );
            $audit->record($tenant, $request->user(), 'system.financial.updated', 'system_settings', $financial, $old?->only(array_keys($validated)), $financial->only(array_keys($validated)));
        });

        return back()->with('status', 'Financial settings saved.');
    }

    public function savePeriod(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        $validated = $request->validate([
            'period_code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
        ]);
        $validated['period_code'] = strtoupper(trim($validated['period_code']));

        $existing = FinancialPeriod::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id)
            ->where('period_code', $validated['period_code'])
            ->lockForUpdate()
            ->first();
        if ($existing?->locked_at) {
            throw ValidationException::withMessages([
                'period_code' => 'Locked financial periods cannot be changed.',
            ]);
        }
        $period = FinancialPeriod::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'company_id' => $company->id, 'period_code' => $validated['period_code']],
            $validated,
        );
        $audit->record($tenant, $request->user(), $existing ? 'system.financial_period.updated' : 'system.financial_period.created', 'system_settings', $period, $existing?->toArray(), $period->toArray());

        return back()->with('status', 'Financial period saved.');
    }

    public function saveRegional(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        $branch = $this->activeBranch($request, $company);
        $validated = $request->validate([
            'timezone' => ['required', 'string', 'timezone:all'],
            'date_format' => ['required', 'in:Y-m-d,d/m/Y,m/d/Y,d-m-Y'],
            'time_format' => ['required', 'in:H:i,h:i A'],
            'number_format' => ['required', 'in:western,indian,comma_dot,dot_comma'],
            'decimal_separator' => ['required', 'in:.|,'],
            'thousands_separator' => ['required', 'in:,|.| |'],
            'default_language' => ['required', 'string', 'max:10'],
        ]);
        $old = $this->configuration->setting($tenant, $company, $branch, 'regional', 'regional');
        $setting = $this->configuration->updateSetting($tenant, $company, $branch, 'regional', 'regional', $validated);
        $audit->record($tenant, $request->user(), 'system.regional.updated', 'system_settings', $setting, $old, $validated);

        return back()->with('status', 'Regional settings saved.');
    }

    public function saveDocuments(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        $branch = $this->activeBranch($request, $company);
        $validated = $request->validate([
            'header' => ['nullable', 'string', 'max:3000'],
            'footer' => ['nullable', 'string', 'max:3000'],
            'terms' => ['nullable', 'string', 'max:10000'],
            'pdf_paper' => ['required', 'in:A4,Letter,A5'],
            'pdf_orientation' => ['required', 'in:portrait,landscape'],
            'invoice_template' => ['required', 'string', 'max:100'],
            'quotation_template' => ['required', 'string', 'max:100'],
        ]);
        $old = $this->configuration->setting($tenant, $company, $branch, 'documents', 'documents');
        $setting = $this->configuration->updateSetting($tenant, $company, $branch, 'documents', 'documents', $validated);
        $audit->record($tenant, $request->user(), 'system.documents.updated', 'system_settings', $setting, $old, $validated);

        return back()->with('status', 'Document settings saved.');
    }

    public function savePos(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        $branch = $this->activeBranch($request, $company);
        abort_unless($branch !== null, 422, 'Select a branch context before configuring POS settings.');
        $validated = $request->validate([
            'receipt_format' => ['required', 'in:thermal-a4,thermal-80,thermal-58'],
            'payment_methods' => ['required', 'array', 'min:1'],
            'payment_methods.*' => ['required', 'string', 'max:40'],
            'cash_rounding' => ['required', 'in:none,nearest,up,down'],
            'barcode_input' => ['required', 'in:manual,scanner,hybrid'],
            'default_selling_mode' => ['required', 'in:retail,wholesale'],
        ]);
        $old = $this->configuration->setting($tenant, $company, $branch, 'pos', 'pos');
        $setting = $this->configuration->updateSetting($tenant, $company, $branch, 'pos', 'pos', $validated);
        $audit->record($tenant, $request->user(), 'system.branch_override.changed', 'system_settings', $setting, $old, $validated);

        return back()->with('status', 'Branch POS settings saved.');
    }

    public function saveQuotationApproval(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        $branch = $this->activeBranch($request, $company);
        $validated = $request->validate([
            'requires_approval' => ['required', 'boolean'],
            'approval_threshold' => ['required', 'numeric', 'min:0'],
            'separation_of_duties' => ['required', 'boolean'],
            'authorized_approver_ids' => ['nullable', 'array'],
            'authorized_approver_ids.*' => ['integer'],
        ]);
        $approverIds = array_values(array_unique(array_map('intval', $validated['authorized_approver_ids'] ?? [])));
        foreach ($approverIds as $approverId) {
            $approver = User::query()->whereKey($approverId)->whereHas('tenantMemberships', fn ($query) => $query->where('tenant_id', $tenant->id)->where('status', 'active'))->first();
            if (! $approver || ! $this->permissions->allows($approver, $tenant, 'quotations.approve')) {
                throw ValidationException::withMessages(['authorized_approver_ids' => 'Every authorized approver must be active in this tenant and hold quotation approval permission.']);
            }
        }
        $value = [
            'requires_approval' => (bool) $validated['requires_approval'],
            'approval_threshold' => (string) $validated['approval_threshold'],
            'separation_of_duties' => (bool) $validated['separation_of_duties'],
            'authorized_approver_ids' => $approverIds,
        ];
        $old = $this->configuration->setting($tenant, $company, $branch, 'quotations', 'approval');
        $setting = $this->configuration->updateSetting($tenant, $company, $branch, 'quotations', 'approval', $value);
        $audit->record($tenant, $request->user(), 'system.quotation_approval.updated', 'system_settings', $setting, $old, $value);

        return back()->with('status', 'Quotation approval configuration saved.');
    }

    public function saveSalesOrderApproval(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $branch = $this->activeBranch($request, $company);
        $validated = $request->validate([
            'requires_approval' => ['required', 'boolean'], 'approval_threshold' => ['required', 'numeric', 'min:0'],
            'separation_of_duties' => ['required', 'boolean'], 'authorized_approver_ids' => ['nullable', 'array'], 'authorized_approver_ids.*' => ['integer'],
        ]);
        $approverIds = array_values(array_unique(array_map('intval', $validated['authorized_approver_ids'] ?? [])));
        foreach ($approverIds as $approverId) {
            $approver = User::query()->whereKey($approverId)->whereHas('tenantMemberships', fn ($q) => $q->where('tenant_id', $tenant->id)->where('status', 'active'))->first();
            if (! $approver || ! $this->permissions->allows($approver, $tenant, 'sales_orders.approve')) {
                throw ValidationException::withMessages(['authorized_approver_ids' => 'Every authorized approver must be active and hold Sales Order approval permission.']);
            }
        }
        $value = ['requires_approval' => (bool) $validated['requires_approval'], 'approval_threshold' => (string) $validated['approval_threshold'], 'separation_of_duties' => (bool) $validated['separation_of_duties'], 'authorized_approver_ids' => $approverIds];
        $old = $this->configuration->setting($tenant, $company, $branch, 'sales_orders', 'approval');
        $setting = $this->configuration->updateSetting($tenant, $company, $branch, 'sales_orders', 'approval', $value);
        $audit->record($tenant, $request->user(), 'system.sales_order_approval.updated', 'system_settings', $setting, $old, $value);

        return back()->with('status', 'Sales Order approval configuration saved.');
    }

    public function saveInvoiceApproval(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $branch = $this->activeBranch($request, $company);
        $validated = $request->validate([
            'requires_approval' => ['required', 'boolean'], 'approval_threshold' => ['required', 'numeric', 'min:0'],
            'separation_of_duties' => ['required', 'boolean'], 'authorized_approver_ids' => ['nullable', 'array'], 'authorized_approver_ids.*' => ['integer'],
        ]);
        $approverIds = array_values(array_unique(array_map('intval', $validated['authorized_approver_ids'] ?? [])));
        foreach ($approverIds as $approverId) {
            $approver = User::query()->whereKey($approverId)->whereHas('tenantMemberships', fn ($q) => $q->where('tenant_id', $tenant->id)->where('status', 'active'))->first();
            if (! $approver || ! $this->permissions->allows($approver, $tenant, 'invoices.approve')) {
                throw ValidationException::withMessages(['authorized_approver_ids' => 'Every authorized approver must be active and hold invoice approval permission.']);
            }
        }
        $value = ['requires_approval' => (bool) $validated['requires_approval'], 'approval_threshold' => (string) $validated['approval_threshold'], 'separation_of_duties' => (bool) $validated['separation_of_duties'], 'authorized_approver_ids' => $approverIds];
        $old = $this->configuration->setting($tenant, $company, $branch, 'invoices', 'approval');
        $setting = $this->configuration->updateSetting($tenant, $company, $branch, 'invoices', 'approval', $value);
        $audit->record($tenant, $request->user(), 'system.invoice_approval.updated', 'system_settings', $setting, $old, $value);

        return back()->with('status', 'Invoice approval configuration saved.');
    }

    public function saveSecurity(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        $validated = $request->validate([
            'session_timeout_minutes' => ['required', 'integer', 'between:5,1440'],
            'invitation_expiry_hours' => ['required', 'integer', 'between:1,720'],
            'password_minimum_length' => ['required', 'integer', 'between:12,64'],
            'password_require_numbers' => ['sometimes', 'boolean'],
            'password_require_mixed_case' => ['sometimes', 'boolean'],
            'password_require_symbols' => ['sometimes', 'boolean'],
            'login_max_attempts' => ['required', 'integer', 'between:3,20'],
        ]);
        $old = $this->configuration->setting($tenant, $company, null, 'security', 'security');
        $setting = $this->configuration->updateSetting($tenant, $company, null, 'security', 'security', $validated);
        $audit->record($tenant, $request->user(), 'system.security.updated', 'system_settings', $setting, $old, $validated);

        return back()->with('status', 'Security settings saved.');
    }

    public function saveTax(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:24', 'alpha_dash'],
            'name' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'numeric', 'decimal:0,4', 'between:0,100'],
            'calculation_method' => ['required', 'in:exclusive,inclusive,mixed'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'tax_registration_number' => ['nullable', 'string', 'max:100'],
            'reporting_code' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['is_active'] = $request->boolean('is_active');

        DB::transaction(function () use ($tenant, $company, $validated, $audit, $request): void {
            $old = TaxCode::query()
                ->where('tenant_id', $tenant->id)
                ->where('company_id', $company->id)
                ->where('code', $validated['code'])
                ->lockForUpdate()
                ->first();
            $tax = TaxCode::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'company_id' => $company->id, 'code' => $validated['code']],
                $validated,
            );
            $audit->record($tenant, $request->user(), $old ? 'system.tax.changed' : 'system.tax.created', 'system_settings', $tax, $old?->toArray(), $tax->toArray());
        });

        return back()->with('status', 'Tax code saved.');
    }

    public function deleteTax(Request $request, TaxCode $tax, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        abort_unless((int) $tax->tenant_id === (int) $tenant->id && (int) $tax->company_id === (int) $company->id, 404);
        $old = $tax->toArray();
        $tax->delete();
        $audit->record($tenant, $request->user(), 'system.tax.deleted', 'system_settings', null, $old, null);

        return back()->with('status', 'Tax code deleted.');
    }

    public function lockPeriod(Request $request, FinancialPeriod $period, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        abort_unless((int) $period->tenant_id === (int) $tenant->id && (int) $period->company_id === (int) $company->id, 404);
        DB::transaction(function () use ($period, $request, $tenant, $audit): void {
            $period = FinancialPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            $old = $period->locked_at ? $period->only(['locked_at', 'locked_by']) : null;
            $period->forceFill(['locked_at' => now(), 'locked_by' => $request->user()->id])->save();
            $audit->record($tenant, $request->user(), 'system.financial_period.locked', 'system_settings', $period, $old, ['locked_at' => $period->locked_at, 'locked_by' => $request->user()->id]);
        });

        return back()->with('status', 'Financial period locked.');
    }

    public function saveNumbering(Request $request, AuditService $audit): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        $validated = $request->validate([
            'document_type' => ['required', Rule::in(array_keys($this->documentTypes()))],
            'branch_id' => ['nullable', 'integer'],
            'prefix' => ['nullable', 'string', 'max:24', 'alpha_dash'],
            'use_financial_year' => ['sometimes', 'boolean'],
            'padding' => ['required', 'integer', 'between:1,12'],
            'reset_policy' => ['required', 'in:never,yearly,monthly'],
            'separator' => ['required', 'in:-,/,_,.'],
        ]);
        $branchId = $validated['branch_id'] ? (int) $validated['branch_id'] : null;
        if ($branchId !== null) {
            abort_unless(Branch::query()->where('company_id', $company->id)->whereKey($branchId)->exists(), 404);
        }

        DB::transaction(function () use ($tenant, $company, $branchId, $validated, $audit, $request): void {
            $sequence = DocumentNumberSequence::query()
                ->where('tenant_id', $tenant->id)
                ->where('company_id', $company->id)
                ->where('branch_id', $branchId)
                ->where('document_type', $validated['document_type'])
                ->lockForUpdate()
                ->first();
            $old = $sequence?->toArray();
            $sequence = DocumentNumberSequence::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'company_id' => $company->id, 'branch_id' => $branchId, 'document_type' => $validated['document_type']],
                [
                    'prefix' => $validated['prefix'] ?? '',
                    'use_financial_year' => $request->boolean('use_financial_year'),
                    'padding' => $validated['padding'],
                    'reset_policy' => $validated['reset_policy'],
                    'separator' => $validated['separator'],
                ],
            );
            $audit->record($tenant, $request->user(), $old ? 'system.numbering.changed' : 'system.numbering.created', 'system_settings', $sequence, $old, $sequence->toArray());
        });

        return back()->with('status', 'Document numbering saved.');
    }

    public function previewNumber(Request $request): RedirectResponse
    {
        [$tenant, $company] = $this->scope($request);
        $validated = $request->validate([
            'document_type' => ['required', Rule::in(array_keys($this->documentTypes()))],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $sequence = DocumentNumberSequence::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id)
            ->where('branch_id', $validated['branch_id'] ? (int) $validated['branch_id'] : null)
            ->where('document_type', $validated['document_type'])
            ->first();

        abort_unless($sequence !== null, 422, 'Save numbering configuration before previewing.');
        $preview = $this->configuration->previewDocumentNumber($sequence);

        return back()->with('number_preview', $preview);
    }

    private function scope(Request $request): array
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $company = $tenant->companies()->orderBy('company_code')->first();
        abort_unless($company !== null, 404, 'Create a company profile before configuring the system.');

        return [$tenant, $company];
    }

    private function activeBranch(Request $request, $company): ?Branch
    {
        $branchId = (int) $request->session()->get('active_branch_id');
        if ($branchId === 0) {
            return null;
        }

        return Branch::query()->where('company_id', $company->id)->find($branchId);
    }

    private function documentTypes(): array
    {
        return [
            'customer' => 'Customer',
            'quotation' => 'Quotation',
            'quotation' => 'Quotation',
            'sales_order' => 'Sales Order',
            'tax_invoice' => 'Tax Invoice',
            'credit_note' => 'Credit Note',
            'debit_note' => 'Debit Note',
            'purchase_order' => 'Purchase Order',
            'goods_receipt' => 'Goods Receipt',
            'payment' => 'Payment',
            'receipt' => 'Receipt',
            'expense' => 'Expense',
            'journal_entry' => 'Journal Entry',
        ];
    }
}
